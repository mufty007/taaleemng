<?php

namespace App\Models;

use App\Enums\BillingModel;
use App\Enums\ClassStructure;
use App\Enums\Plan;
use App\Enums\SchoolStatus;
use App\Enums\SchoolType;
use App\Support\Billing\AddonCatalog;
use Database\Factories\SchoolFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A tenant. Platform-level model: it is not itself scoped by school.
 *
 * @property SchoolStatus $status
 * @property SchoolType $school_type
 * @property Carbon|null $trial_ends_at
 * @property Plan $plan
 * @property BillingModel $billing_model
 * @property ClassStructure $class_structure
 * @property int|null $price_per_student
 * @property int|null $max_students
 * @property int|null $max_staff
 * @property Carbon|null $paid_until
 * @property bool $auto_renew
 * @property list<string>|null $disabled_modules
 * @property array<string, mixed>|null $setup_checklist
 * @property array<string, mixed>|null $role_onboarding
 * @property-read int|null $students_count Only on SchoolDirectory queries.
 * @property-read int|null $staff_count Only on SchoolDirectory queries.
 * @property-read Carbon|null $last_active_at Only on SchoolDirectory queries.
 */
#[Fillable([
    'name', 'slug', 'short_code', 'dnemis_code', 'logo_path', 'motto', 'address', 'state', 'lga',
    'phone', 'email', 'website', 'school_type', 'curriculum_type', 'status', 'trial_ends_at',
    'plan', 'billing_model', 'price_per_student', 'billing_cycle', 'paid_until', 'auto_renew', 'disabled_modules', 'billing_notes',
    'max_students', 'max_staff', 'class_structure', 'setup_checklist', 'role_onboarding',
    'vice_principal_enabled', 'vice_principal_rights',
])]
class School extends Model
{
    /** @use HasFactory<SchoolFactory> */
    use HasFactory, HasUlids, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SchoolStatus::class,
            'school_type' => SchoolType::class,
            'trial_ends_at' => 'datetime',
            'plan' => Plan::class,
            'billing_model' => BillingModel::class,
            'class_structure' => ClassStructure::class,
            'price_per_student' => 'integer',
            'max_students' => 'integer',
            'max_staff' => 'integer',
            'paid_until' => 'date',
            'auto_renew' => 'boolean',
            'disabled_modules' => 'array',
            'setup_checklist' => 'array',
            'role_onboarding' => 'array',
            'vice_principal_enabled' => 'boolean',
            'vice_principal_rights' => 'array',
        ];
    }

    /**
     * Whether the school can use a module (see App\Support\Platform\Modules): Ta'aleem hasn't
     * switched it off, and if it is a paid add-on, the school has it.
     */
    public function hasModule(string $module): bool
    {
        return ! in_array($module, $this->modulesOff(), true);
    }

    /**
     * Modules the school can't use: switched off by Ta'aleem, or paid add-ons it doesn't have.
     *
     * @return list<string>
     */
    public function modulesOff(): array
    {
        $off = $this->disabled_modules ?? [];

        foreach (AddonCatalog::keys() as $module) {
            if (! $this->hasAddon($module)) {
                $off[] = $module;
            }
        }

        return array_values(array_unique($off));
    }

    /**
     * Whether the school may use a paid add-on today: it is paid up or free, or the
     * school is on its free trial (which includes every add-on).
     */
    public function hasAddon(string $module): bool
    {
        return $this->status === SchoolStatus::Trial || ($this->addonFor($module)?->isActive() ?? false);
    }

    public function addonFor(string $module): ?SchoolAddon
    {
        return $this->loadMissing('addons')->addons->firstWhere('module', $module);
    }

    /**
     * @return HasMany<SchoolAddon, $this>
     */
    public function addons(): HasMany
    {
        return $this->hasMany(SchoolAddon::class);
    }

    /**
     * Price per student per term in kobo: the school's own price, else its plan's.
     */
    public function pricePerStudent(): ?int
    {
        return $this->price_per_student ?? $this->plan->defaultPrice();
    }

    /**
     * @return HasMany<SchoolInvoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(SchoolInvoice::class)->latest('issued_on')->latest('id');
    }

    /**
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return BelongsToMany<User, $this, Membership, 'membership'>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(Membership::class)
            ->as('membership')
            ->withPivot(['id', 'status', 'joined_at', 'last_active_at'])
            ->withTimestamps();
    }

    public function allowsAccess(): bool
    {
        return $this->status->allowsAccess();
    }

    public function logoUrl(): ?string
    {
        if (! $this->logo_path || ! Storage::disk('public')->exists($this->logo_path)) {
            return null;
        }

        return '/storage/'.ltrim(str_replace('\\', '/', $this->logo_path), '/');
    }

    public function initials(): string
    {
        return Str::of($this->name)
            ->replaceMatches('/[^A-Za-z\s]/', '')
            ->explode(' ')
            ->filter()
            ->take(2)
            ->map(fn (string $part): string => Str::upper(Str::substr($part, 0, 1)))
            ->implode('');
    }
}
