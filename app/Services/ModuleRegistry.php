<?php

namespace App\Services;

use Nwidart\Modules\Facades\Module;
use Nwidart\Modules\Module as InstalledModule;

/**
 * The modules under Modules/ and whether the superuser has switched them on. A module added later (a new folder with
 * its module.json) shows up here by itself and starts switched on. Its module.json may carry label, summary, icon,
 * permission (who sees it in the module picker) and core (cannot be switched off).
 *
 * Switching a module off keeps its data and routes; its pages answer 403 and its menus are hidden.
 */
class ModuleRegistry
{
    public const SETTING = 'modules_disabled';

    /** @var list<array{name: string, alias: string, label: string, summary: string, icon: string, core: bool, permission: ?string, active: bool, priority: int}>|null */
    private ?array $modules = null;

    public function __construct(private Branding $brand) {}

    /**
     * @return list<array{name: string, alias: string, label: string, summary: string, icon: string, core: bool, permission: ?string, active: bool, priority: int}>
     */
    public function all(): array
    {
        if ($this->modules !== null) {
            return $this->modules;
        }
        $disabled = $this->disabled();
        $modules = array_map(function (InstalledModule $module) use ($disabled): array {
            $alias = (string) $module->get('alias', $module->getLowerName());
            $core = (bool) $module->get('core', false);

            return [
                'name' => $module->getName(),
                'alias' => $alias,
                'label' => (string) $module->get('label', $module->getName()),
                'summary' => (string) $module->get('summary', $module->getDescription()),
                'icon' => (string) $module->get('icon', 'grid'),
                'core' => $core,
                'permission' => $module->get('permission'),
                'active' => $core || ! in_array($alias, $disabled, true),
                'priority' => (int) $module->get('priority', 0),
            ];
        }, array_values(Module::all()));
        usort($modules, fn (array $a, array $b): int => [$a['priority'], $a['name']] <=> [$b['priority'], $b['name']]);

        return $this->modules = $modules;
    }

    /** @return array{name: string, alias: string, label: string, summary: string, icon: string, core: bool, permission: ?string, active: bool, priority: int}|null */
    public function find(string $alias): ?array
    {
        foreach ($this->all() as $module) {
            if ($module['alias'] === $alias) {
                return $module;
            }
        }

        return null;
    }

    /** True for a switched-on module, and for anything that is not a module (chat, superuser, account pages). */
    public function isActive(string $alias): bool
    {
        return $this->find($alias)['active'] ?? true;
    }

    /**
     * Keep the given modules on and switch the rest off; core modules stay on whatever is sent.
     *
     * @param  list<string>  $active
     * @return array{on: list<string>, off: list<string>} labels of the modules whose state changed
     */
    public function save(array $active): array
    {
        $before = array_column($this->all(), 'active', 'alias');
        $off = array_values(array_map(fn (array $module) => $module['alias'], array_filter($this->all(), fn (array $module) => ! $module['core'] && ! in_array($module['alias'], $active, true))));
        $this->brand->save([self::SETTING => implode(',', $off)]);
        $this->modules = null;

        $changed = ['on' => [], 'off' => []];
        foreach ($this->all() as $module) {
            if ($module['active'] !== ($before[$module['alias']] ?? true)) {
                $changed[$module['active'] ? 'on' : 'off'][] = $module['label'];
            }
        }

        return $changed;
    }

    /** @return list<string> */
    private function disabled(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->brand->get(self::SETTING)))));
    }
}
