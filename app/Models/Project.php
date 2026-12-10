<?php

namespace App\Models;

use App\Services\ModuleRegistry;
use Illuminate\Database\Eloquent\Builder;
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

    protected $fillable = ['code', 'name', 'client', 'location', 'project_client_id', 'project_type_id', 'work_site_id', 'description', 'status', 'starts_on', 'ends_on', 'budget'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'is_demo' => 'boolean', 'budget' => 'integer'];
    }

    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'project_employee');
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

    public static function available(?User $user): bool
    {
        return $user?->can('project.view') && app(ModuleRegistry::class)->isActive('project');
    }

    public static function references(?User $user, bool $openOnly = true): array
    {
        return self::available($user)
            ? self::query()->when($openOnly, fn (Builder $projects) => $projects->open())
                ->orderBy('code')->get(['id', 'code', 'name', 'is_demo'])->pluck('label', 'id')->all()
            : [];
    }

    public static function referenceRules(?User $user, bool $openOnly = true): array
    {
        if (! self::available($user)) {
            return ['prohibited'];
        }

        return [
            'nullable', 'integer',
            $openOnly ? Rule::exists('projects', 'id')->whereIn('status', self::OPEN) : Rule::exists('projects', 'id'),
        ];
    }

    public static function lockOpen(int $id): self
    {
        return self::query()->whereKey($id)->open()->lockForUpdate()->first()
            ?? throw ValidationException::withMessages(['project_id' => 'Project sudah ditutup.']);
    }
}
