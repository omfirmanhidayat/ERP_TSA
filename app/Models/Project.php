<?php

namespace App\Models;

use App\Services\ModuleConnections;
use App\Services\ModuleRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class Project extends Model
{
    use HasFactory;

    public const STATUSES = ['planning' => 'Perencanaan', 'active' => 'Berjalan', 'on_hold' => 'Ditunda', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'];

    public const OPEN = ['planning', 'active', 'on_hold'];

    protected $fillable = ['code', 'name', 'client', 'location', 'project_client_id', 'project_type_id', 'workflow', 'hidden_parts', 'work_site_id', 'pic_employee_id', 'description', 'status', 'starts_on', 'ends_on', 'budget', 'contract_value'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'is_demo' => 'boolean', 'budget' => 'integer', 'contract_value' => 'integer', 'hidden_parts' => 'array'];
    }

    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'project_employee');
    }

    /** Person in charge, an employee from HRIS. */
    public function pic(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'pic_employee_id');
    }

    public function clientRecord(): BelongsTo
    {
        return $this->belongsTo(ProjectClient::class, 'project_client_id');
    }

    public function projectType(): BelongsTo
    {
        return $this->belongsTo(ProjectType::class);
    }

    public function workSite(): BelongsTo
    {
        return $this->belongsTo(WorkSite::class);
    }

    public function workSites(): BelongsToMany
    {
        return $this->belongsToMany(WorkSite::class, 'project_work_site')->orderBy('work_sites.name');
    }

    public function displayedClient(): ?string
    {
        return $this->clientRecord?->label ?? $this->client;
    }

    public function displayedLocation(): ?string
    {
        $sites = $this->relationLoaded('workSites')
            ? $this->workSites
            : $this->workSites()->get(['work_sites.id', 'work_sites.name']);

        if ($sites->isNotEmpty()) {
            return $sites->pluck('name')->implode(', ');
        }

        return $this->workSite?->name ?? $this->location;
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN);
    }

    public function getLabelAttribute(): string
    {
        return $this->code.' · '.$this->name.($this->is_demo ? ' (Simulasi)' : '');
    }

    /** True when [user] may see projects; with [from], also only while that module is connected to Project. */
    public static function available(?User $user, ?string $from = null): bool
    {
        return $user?->can('project.view') && app(ModuleRegistry::class)->isActive('project')
            && ($from === null || app(ModuleConnections::class)->linked($from, 'project'));
    }

    public static function references(?User $user, bool $openOnly = true, ?string $from = null): array
    {
        return self::available($user, $from)
            ? self::query()->when($openOnly, fn (Builder $projects) => $projects->open())
                ->orderBy('code')->get(['id', 'code', 'name', 'is_demo'])->pluck('label', 'id')->all()
            : [];
    }

    public static function referenceRules(?User $user, bool $openOnly = true, ?string $from = null): array
    {
        if (! self::available($user, $from)) {
            return ['prohibited'];
        }

        return [
            'nullable', 'integer',
            $openOnly ? Rule::exists('projects', 'id')->whereIn('status', self::OPEN) : Rule::exists('projects', 'id'),
        ];
    }

    /**
     * Validation for a project picked in a module that has no project permission check of its own, such as Inventory:
     * the field must stay empty while that module is not connected to Project.
     */
    public static function linkedRules(string $from): array
    {
        return app(ModuleConnections::class)->linked($from, 'project') ? ['nullable', 'exists:projects,id'] : ['prohibited'];
    }

    /**
     * Projects to pick from in [from], none while that module is not connected to Project.
     *
     * @return Collection<int, self>
     */
    public static function linkedList(string $from, bool $openOnly = false): Collection
    {
        return app(ModuleConnections::class)->linked($from, 'project')
            ? self::query()->when($openOnly, fn (Builder $projects) => $projects->open())->orderBy('name')->get()
            : new Collection;
    }

    public static function lockOpen(int $id): self
    {
        return self::query()->whereKey($id)->open()->lockForUpdate()->first()
            ?? throw ValidationException::withMessages(['project_id' => 'Project sudah ditutup.']);
    }
}
