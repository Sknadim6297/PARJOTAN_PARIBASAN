<?php

namespace App\Http\Controllers;

use App\Http\Resources\FranchiseResource;
use App\Http\Resources\MasterFranchiseResource;
use App\Models\Franchise;
use App\Models\MasterFranchise;
use App\Models\Role;
use App\Models\User;
use App\Services\FranchiseFinancialService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FranchiseController extends Controller
{
    private const RELATIONS = [
        'user:id,public_id,name,email',
        'sponsor.user:id,public_id,name',
        'creator:id,public_id,name',
    ];

    private const CONTACT_FIELDS = ['mobile', 'address', 'city', 'state', 'pin_code'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'sponsor' => ['nullable', 'string', 'regex:/^PPMF[0-9]{6}$/D'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $query = Franchise::query()->with(self::RELATIONS)->orderByDesc('id');
        if (! empty($filters['sponsor'])) {
            $query->whereHas('sponsor.user', fn (Builder $user): Builder => $user->where('public_id', $filters['sponsor']));
        }
        $search = $filters['search'] ?? '';
        if ($search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $mobile = preg_replace('/[\s().-]+/', '', $search);
            $mobilePattern = '%'.strtr($mobile !== '' ? $mobile : $search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $query) use ($pattern, $mobilePattern): void {
                $query->whereRaw("mobile LIKE ? ESCAPE '!'", [$mobilePattern])
                    ->orWhereHas('user', function (Builder $user) use ($pattern): void {
                        $user->whereRaw("public_id LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereRaw("name LIKE ? ESCAPE '!'")
                            ->addBinding($pattern, 'where')
                            ->orWhereRaw("email LIKE ? ESCAPE '!'")
                            ->addBinding($pattern, 'where');
                    })
                    ->orWhereHas('sponsor.user', function (Builder $user) use ($pattern): void {
                        $user->whereRaw("public_id LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereRaw("name LIKE ? ESCAPE '!'")
                            ->addBinding($pattern, 'where');
                    });
            });
        }

        return FranchiseResource::collection($query->paginate($filters['per_page'] ?? 20)->withQueryString());
    }

    public function store(Request $request, FranchiseFinancialService $financials): FranchiseResource
    {
        abort_unless($request->user()?->hasRole(Role::ADMIN), 403, 'Administrator access is required.');
        $data = $this->validateProfile($request, null, true, true);
        $sponsor = $this->resolveSponsor($data['master_franchise_id']);
        $profile = $this->writeProfile(function () use ($data, $request, $sponsor, $financials): Franchise {
            return $this->createProfile($data, $request->user(), $sponsor, $financials);
        });

        return new FranchiseResource($profile->load(self::RELATIONS));
    }

    public function storeForSponsor(Request $request, FranchiseFinancialService $financials): FranchiseResource
    {
        $actor = $request->user();
        abort_unless($actor?->hasRole(Role::MASTER_FRANCHISE), 403, 'Master Franchise access is required.');
        $sponsor = $actor->masterFranchise()->firstOrFail();
        $data = $this->validateProfile($request, null, false, false);
        $profile = $this->writeProfile(fn (): Franchise => $this->createProfile($data, $actor, $sponsor, $financials));

        return new FranchiseResource($profile->load(self::RELATIONS));
    }

    public function sponsorLookup(Request $request): MasterFranchiseResource
    {
        $actor = $request->user();
        abort_unless($actor?->hasRole(Role::MASTER_FRANCHISE), 403, 'Master Franchise access is required.');

        return new MasterFranchiseResource($actor->masterFranchise()->with(['user:id,public_id,name,email', 'creator:id,public_id,name'])->firstOrFail());
    }

    public function show(string $id): FranchiseResource
    {
        return new FranchiseResource($this->findProfile($id)->load(self::RELATIONS));
    }

    public function update(Request $request, string $id): FranchiseResource
    {
        $profile = $this->findProfile($id);
        $data = $this->validateProfile($request, $profile->user_id, false);
        $profile = $this->writeProfile(function () use ($profile, $data): Franchise {
            $profile = Franchise::query()->lockForUpdate()->findOrFail($profile->id);
            $user = $profile->user()->lockForUpdate()->firstOrFail();
            $user->fill(Arr::only($data, ['name', 'email']));
            if ($user->isDirty('email')) $user->email_verified_at = null;
            $user->save();
            $profile->fill(Arr::only($data, self::CONTACT_FIELDS))->touch();
            return $profile;
        });

        return new FranchiseResource($profile->load(self::RELATIONS));
    }

    private function createProfile(array $data, User $creator, MasterFranchise $sponsor, FranchiseFinancialService $financials): Franchise
    {
        $counter = DB::table('public_id_sequences')->where('prefix', 'PPFR');
        $number = (int) $counter->lockForUpdate()->firstOrFail()->next_number;
        abort_if($number > 999999, 409, 'The Franchise ID range is exhausted.');
        $user = new User(Arr::only($data, ['name', 'email', 'password']));
        $user->public_id = sprintf('PPFR%06d', $number);
        $user->save();
        $user->roles()->attach(Role::query()->where('name', Role::FRANCHISE)->firstOrFail());
        $profile = new Franchise(Arr::only($data, self::CONTACT_FIELDS));
        $profile->sponsor()->associate($sponsor);
        $profile->creator()->associate($creator);
        $profile->registration_date = today();
        $profile->status = 'active';
        $user->franchise()->save($profile);
        $counter->update(['next_number' => $number + 1]);
        $financials->createObligation($profile);
        $initialAmount = (int) ($data['initial_payment_amount_paise'] ?? 0);
        if ($initialAmount > 0) {
            $proofPath = isset($data['initial_payment_proof']) ? $data['initial_payment_proof']->store('payment-proofs', 'local') : null;
            $financials->createPayment($profile, $creator, [
                'amount_paise' => FranchiseFinancialService::TOTAL_FEE_PAISE,
                'payment_method' => $data['initial_payment_method'],
                'transaction_reference' => $data['initial_transaction_reference'] ?? null,
                'payment_date' => $data['initial_payment_date'],
                'remarks' => $data['initial_payment_remarks'] ?? null,
                'proof_path' => $proofPath,
                'idempotency_key' => (string) Str::uuid(),
            ], $creator->hasRole(Role::ADMIN));
        }
        return $profile;
    }

    private function findProfile(string $id): Franchise
    {
        return Franchise::query()->whereHas('user', fn (Builder $query) => $query->where('public_id', $id))->firstOrFail();
    }

    private function resolveSponsor(string $id): MasterFranchise
    {
        return MasterFranchise::query()->whereHas('user', fn (Builder $query) => $query->where('public_id', $id))->first()
            ?? throw ValidationException::withMessages(['master_franchise_id' => 'Select a valid Master Franchise sponsor.']);
    }

    private function validateProfile(Request $request, ?int $userId = null, bool $sponsorRequired = true, bool $adminInitialPayment = false): array
    {
        if (is_string($request->input('email'))) $request->merge(['email' => Str::lower($request->input('email'))]);
        if (is_string($request->input('mobile'))) $request->merge(['mobile' => preg_replace('/[\s().-]+/', '', $request->input('mobile'))]);
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:254', Rule::unique('users')->ignore($userId)],
            'mobile' => ['required', 'string', 'regex:/^\+?[0-9]{7,15}$/D'],
            'address' => ['required', 'string', 'max:500'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:100'],
            'pin_code' => ['required', 'string', 'digits:6'],
            'password' => $userId === null ? ['bail', 'required', 'string', 'min:12', 'confirmed', function (string $field, string $value, Closure $fail): void {
                if (strlen($value) > 72 || str_contains($value, "\0")) $fail('The password must be at most 72 bytes and must not contain null characters.');
            }] : ['prohibited'],
            'password_confirmation' => $userId === null ? ['required', 'string'] : ['prohibited'],
        ];
        if ($sponsorRequired) $rules['master_franchise_id'] = ['required', 'string', 'regex:/^PPMF[0-9]{6}$/D'];
        else $rules['master_franchise_id'] = ['prohibited'];
        if ($userId === null) {
            $rules['initial_payment_amount_paise'] = ['required', 'integer', Rule::in([FranchiseFinancialService::TOTAL_FEE_PAISE])];
            $rules['initial_payment_method'] = ['required', Rule::in(['cash', 'upi', 'bank_transfer', 'cheque'])];
            $rules['initial_transaction_reference'] = ['nullable', 'string', 'max:120', 'required_if:initial_payment_method,upi,bank_transfer,cheque'];
            $rules['initial_payment_date'] = ['required', 'date', 'before_or_equal:today'];
            $rules['initial_payment_remarks'] = ['nullable', 'string', 'max:2000'];
            $rules['initial_payment_proof'] = ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png'];
            $rules['initial_payment_confirm_received'] = $adminInitialPayment ? ['required', 'accepted'] : ['prohibited'];
        }
        return $request->validate($rules, ['email.unique' => 'An account with this email already exists.', 'mobile.regex' => 'Enter a mobile number with 7 to 15 digits and an optional leading +.']);
    }

    private function writeProfile(Closure $write): Franchise
    {
        try {
            return DB::transaction($write, 3);
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains($exception->errorInfo[2] ?? '', 'users_email_unique')) throw ValidationException::withMessages(['email' => 'An account with this email already exists.']);
            throw $exception;
        }
    }
}
