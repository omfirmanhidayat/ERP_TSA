<?php

namespace App\Services;

/**
 * Which modules work together. Each link lets one module use another's data, such as tagging an asset transaction with
 * a project or posting asset depreciation to Accounting. The superuser can switch a single link off, or put a module on
 * standalone so it uses none of its links. A link works only while both modules are switched on.
 */
class ModuleConnections
{
    public const STANDALONE_SETTING = 'modules_standalone';

    public const LINKS_OFF_SETTING = 'module_links_off';

    /** @var array<string, array{modules: array{string, string}, detail: string}> */
    public const LINKS = [
        'hris_project' => ['modules' => ['hris', 'project'], 'detail' => 'Penugasan karyawan ke project, bonus SPK di payroll, dan daftar karyawan di halaman project.'],
        'asset_project' => ['modules' => ['asset', 'project'], 'detail' => 'Penerimaan, serah terima, dan pelepasan aset ditautkan ke project, serta daftar aset di halaman project.'],
        'accounting_project' => ['modules' => ['accounting', 'project'], 'detail' => 'Tagihan, invoice, jurnal, dan anggaran per project, RAB project, serta ringkasan keuangan di halaman project.'],
        'inventory_project' => ['modules' => ['inventory', 'project'], 'detail' => 'Permintaan material, PO, barang masuk, barang keluar, dan retur ditautkan ke project.'],
        'accounting_asset' => ['modules' => ['accounting', 'asset'], 'detail' => 'Register aset tetap, jurnal depresiasi, dan pelepasan aset dicatat di Accounting.'],
    ];

    public function __construct(private Branding $brand, private ModuleRegistry $modules) {}

    /** True when [first] may use [second]'s data: both on, neither standalone, and their link not switched off. */
    public function linked(string $first, string $second): bool
    {
        $key = $this->key($first, $second);

        return $key !== null
            && ! in_array($key, $this->linksOff(), true)
            && ! $this->standalone($first) && ! $this->standalone($second)
            && $this->modules->isActive($first) && $this->modules->isActive($second);
    }

    public function standalone(string $module): bool
    {
        return in_array($module, $this->list(self::STANDALONE_SETTING), true);
    }

    /** @return list<string> aliases of the modules that have at least one link */
    public function connectable(): array
    {
        return array_values(array_unique(array_merge(...array_column(self::LINKS, 'modules'))));
    }

    /**
     * Every link with its two modules' labels and whether it works right now.
     *
     * @return array<string, array{modules: array{string, string}, labels: array{string, string}, detail: string, on: bool, working: bool, reason: ?string}>
     */
    public function links(): array
    {
        $links = [];
        foreach (self::LINKS as $key => $link) {
            [$first, $second] = $link['modules'];
            $labels = [$this->label($first), $this->label($second)];
            $reason = null;
            foreach ($link['modules'] as $index => $module) {
                if (! $this->modules->isActive($module)) {
                    $reason ??= $labels[$index].' nonaktif';
                } elseif ($this->standalone($module)) {
                    $reason ??= $labels[$index].' standalone';
                }
            }
            $on = ! in_array($key, $this->linksOff(), true);
            $links[$key] = [...$link, 'labels' => $labels, 'on' => $on, 'working' => $on && $reason === null, 'reason' => $reason];
        }

        return $links;
    }

    /**
     * @param  list<string>  $standalone  module aliases that use no link
     * @param  list<string>  $linksOn  keys of [LINKS] that stay switched on
     */
    public function save(array $standalone, array $linksOn): void
    {
        $this->brand->save([
            self::STANDALONE_SETTING => implode(',', array_values(array_intersect($this->connectable(), $standalone))),
            self::LINKS_OFF_SETTING => implode(',', array_values(array_diff(array_keys(self::LINKS), $linksOn))),
        ]);
    }

    public function label(string $module): string
    {
        return $this->modules->find($module)['label'] ?? ucfirst($module);
    }

    private function key(string $first, string $second): ?string
    {
        foreach (self::LINKS as $key => $link) {
            if ($link['modules'] === [$first, $second] || $link['modules'] === [$second, $first]) {
                return $key;
            }
        }

        return null;
    }

    /** @return list<string> */
    private function linksOff(): array
    {
        return $this->list(self::LINKS_OFF_SETTING);
    }

    /** @return list<string> */
    private function list(string $setting): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->brand->get($setting)))));
    }
}
