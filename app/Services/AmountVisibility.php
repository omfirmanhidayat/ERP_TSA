<?php

namespace App\Services;

/**
 * Who may see money figures (contract values, budgets, costs, stock and asset values) outside Accounting.
 *
 * Each module has its own permission, set per role on the Role & Akses page. Without it the page still opens,
 * but every amount is shown masked and the sections that are only about money are left out.
 */
final class AmountVisibility
{
    /** @var array<string, string> */
    public const MODULES = ['project' => 'Project', 'inventory' => 'Inventory', 'asset' => 'Aset'];

    public const MASK = '•••';

    public static function permission(string $module): string
    {
        return $module.'.amounts.view';
    }

    /** Whether the signed-in user may see the amounts of a module; the module of the current page when none is named. */
    public static function visible(?string $module = null): bool
    {
        $module ??= self::currentModule();
        if ($module === null || ! isset(self::MODULES[$module])) {
            return true;
        }

        $user = auth()->user();

        return $user !== null && ($user->can(self::permission($module)) || ($module === 'inventory' && $user->can('inventory.manage')));
    }

    public static function currentModule(): ?string
    {
        foreach (array_keys(self::MODULES) as $module) {
            if (request()->routeIs($module.'.*')) {
                return $module;
            }
        }

        return null;
    }

    /** "Rp 1.250.000", or "Rp •••" for someone who may not see the module's amounts. */
    public static function rupiah(int|float|string|null $value, ?string $module = null): string
    {
        return 'Rp '.(self::visible($module) ? number_format((float) $value, 0, ',', '.') : self::MASK);
    }

    /** Hides every "Rp 1.250.000" or "Rp 12 jt" inside an already escaped piece of HTML. */
    public static function maskHtml(string $html, ?string $module = null): string
    {
        return self::visible($module) ? $html : (string) preg_replace('/Rp(?:\s|&nbsp;)*-?[\d.,]+(?:\s*(?:jt|rb|M)\b)?/u', 'Rp '.self::MASK, $html);
    }
}
