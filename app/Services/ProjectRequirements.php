<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Validation\Rule;

class ProjectRequirements
{
    public const FORMS = [
        'employee' => ['HRIS', 'Tambah dan ubah penugasan karyawan'],
        'asset_transaction' => ['Aset', 'Penerimaan, pelepasan, serah terima, penyesuaian, dan aset hilang'],
        'accounting_document' => ['Accounting', 'Tagihan supplier dan invoice pelanggan'],
        'accounting_entry' => ['Accounting', 'Jurnal umum, kas dan bank, serta Pencatatan Laporan termasuk Persediaan'],
        'accounting_budget' => ['Accounting', 'Anggaran per akun atau divisi'],
    ];

    /** The module each form belongs to; its project field follows that module's link to Project. */
    public const FORM_MODULES = [
        'employee' => 'hris',
        'asset_transaction' => 'asset',
        'accounting_document' => 'accounting',
        'accounting_entry' => 'accounting',
        'accounting_budget' => 'accounting',
    ];

    public function __construct(private readonly Branding $brand, private readonly ModuleRegistry $modules, private readonly ModuleConnections $connections) {}

    /** True when Project is on and, for a form, its module is connected to Project. */
    public function active(?string $form = null): bool
    {
        return $this->modules->isActive('project')
            && ($form === null || ! isset(self::FORM_MODULES[$form]) || $this->connections->linked(self::FORM_MODULES[$form], 'project'));
    }

    public function mode(string $form): string
    {
        return $this->brand->get('project_selection_'.$form) ?? (config('project.selection_required') ? 'required' : 'optional');
    }

    public function required(string $form): bool
    {
        return $this->active($form) && $this->mode($form) === 'required';
    }

    public function rules(string $form): array
    {
        return $this->active($form)
            ? [$this->required($form) ? 'required' : 'nullable', 'integer', Rule::exists('projects', 'id')->whereIn('status', Project::OPEN)]
            : ['prohibited'];
    }

    public function options(?string $form = null): array
    {
        return $this->active($form) ? Project::open()->orderBy('code')->get(['id', 'code', 'name', 'is_demo'])->pluck('label', 'id')->all() : [];
    }

    public function save(array $modes): void
    {
        $settings = [];
        foreach ($modes as $form => $mode) {
            $settings['project_selection_'.$form] = $mode;
        }
        $this->brand->save($settings);
    }
}
