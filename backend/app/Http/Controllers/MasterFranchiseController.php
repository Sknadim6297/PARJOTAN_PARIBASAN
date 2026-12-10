<?php

namespace App\Http\Controllers;

use App\Http\Resources\MasterFranchiseResource;
use App\Models\MasterFranchise;
use App\Models\Role;
use App\Models\User;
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

class MasterFranchiseController extends Controller
{
    private const RELATIONS = ['user:id,public_id,name,email', 'creator:id,public_id,name', 'franchises.user:id,public_id,name,email'];

    private const CONTACT_FIELDS = ['mobile', 'address', 'city', 'state', 'pin_code'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = MasterFranchise::query()->with(self::RELATIONS)->orderByDesc('id');
        $search = $filters['search'] ?? '';
        if ($search !== '') {
            // Bind the term and treat wildcard characters in user input literally.
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $mobile = preg_replace('/[\s().-]+/', '', $search);
            $mobilePattern = '%'.strtr($mobile !== '' ? $mobile : $search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

            $query->where(function (Builder $query) use ($pattern, $mobilePattern): void {
                $query->whereRaw("mobile LIKE ? ESCAPE '!'", [$mobilePattern])
                    ->orWhereHas('user', function (Builder $user) use ($pattern): void {
                        $user->whereRaw("public_id LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereRaw("email LIKE ? ESCAPE '!'", [$pattern]);
                    });
            });
        }

        return MasterFranchiseResource::collection(
            $query->paginate($filters['per_page'] ?? 20)->withQueryString()
        );
    }

    public function store(Request $request): MasterFranchiseResource
    {
        $data = $this->validateProfile($request);
        $profile = $this->writeProfile(function () use ($data, $request): MasterFranchise {
            // Only one transaction can allocate the next Master Franchise ID at a time.
            $counter = DB::table('public_id_sequences')->where('prefix', 'PPMF');
            $number = (int) $counter->lockForUpdate()->firstOrFail()->next_number;
            abort_if($number > 999999, 409, 'The Master Franchise ID range is exhausted.');

            $user = new User(Arr::only($data, ['name', 'email', 'password']));
            $user->public_id = sprintf('PPMF%06d', $number);
            $user->save();
            $user->roles()->attach(Role::query()->where('name', Role::MASTER_FRANCHISE)->firstOrFail());

            $profile = new MasterFranchise(Arr::only($data, self::CONTACT_FIELDS));
            $profile->creator()->associate($request->user());
            $profile->registration_date = today();
            $profile->status = 'active';
            $user->masterFranchise()->save($profile);
            $counter->update(['next_number' => $number + 1]);

            return $profile;
        });

        return new MasterFranchiseResource($profile->load(self::RELATIONS));
    }

    public function show(string $id): MasterFranchiseResource
    {
        return new MasterFranchiseResource($this->findProfile($id)->load(self::RELATIONS));
    }

    public function options(Request $request): AnonymousResourceCollection
    {
        $items = MasterFranchise::query()->with('user:id,public_id,name')->orderBy('id')->get();
        return MasterFranchiseResource::collection($items);
    }

    public function update(Request $request, string $id): MasterFranchiseResource
    {
        $profile = $this->findProfile($id);
        $data = $this->validateProfile($request, $profile->user_id);

        $profile = $this->writeProfile(function () use ($profile, $data): MasterFranchise {
            $profile = MasterFranchise::query()->lockForUpdate()->findOrFail($profile->id);
            $user = $profile->user()->lockForUpdate()->firstOrFail();
            $user->fill(Arr::only($data, ['name', 'email']));
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }
            $user->save();
            $profile->fill(Arr::only($data, self::CONTACT_FIELDS))->touch();

            return $profile;
        });

        return new MasterFranchiseResource($profile->load(self::RELATIONS));
    }

    private function findProfile(string $id): MasterFranchise
    {
        return MasterFranchise::query()
            ->whereHas('user', fn (Builder $query) => $query->where('public_id', $id))
            ->firstOrFail();
    }

    private function validateProfile(Request $request, ?int $userId = null): array
    {
        $email = $request->input('email');
        $mobile = $request->input('mobile');
        if (is_string($email)) {
            $request->merge(['email' => Str::lower($email)]);
        }
        if (is_string($mobile)) {
            $request->merge(['mobile' => preg_replace('/[\s().-]+/', '', $mobile)]);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:254', Rule::unique('users')->ignore($userId)],
            'mobile' => ['required', 'string', 'regex:/^\+?[0-9]{7,15}$/D'],
            'address' => ['required', 'string', 'max:500'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:100'],
            'pin_code' => ['required', 'string', 'digits:6'],
            'password' => $userId === null
                ? ['bail', 'required', 'string', 'min:12', 'confirmed', function (string $field, string $value, Closure $fail): void {
                    if (strlen($value) > 72 || str_contains($value, "\0")) {
                        $fail('The password must be at most 72 bytes and must not contain null characters.');
                    }
                }]
                : ['prohibited'],
            'password_confirmation' => $userId === null ? ['required', 'string'] : ['prohibited'],
        ], [
            'email.unique' => 'An account with this email already exists.',
            'mobile.regex' => 'Enter a mobile number with 7 to 15 digits and an optional leading +.',
        ]);
    }

    private function writeProfile(Closure $write): MasterFranchise
    {
        try {
            return DB::transaction($write, 3);
        } catch (UniqueConstraintViolationException $exception) {
            // The unique index also covers requests that passed validation concurrently.
            $duplicateEmail = str_contains($exception->errorInfo[2] ?? '', 'users_email_unique');
            if ($duplicateEmail) {
                throw ValidationException::withMessages(['email' => 'An account with this email already exists.']);
            }

            throw $exception;
        }
    }
}
