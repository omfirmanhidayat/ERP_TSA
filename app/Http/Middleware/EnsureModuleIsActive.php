<?php

namespace App\Http\Middleware;

use App\Services\ModuleRegistry;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Closes the pages of a module the superuser switched off. On the web the module is read from the route name
 * (asset.*, report.*); mobile API routes name it as a parameter: ->middleware('module:asset').
 */
class EnsureModuleIsActive
{
    public function __construct(private ModuleRegistry $modules) {}

    public function handle(Request $request, Closure $next, ?string $alias = null): Response
    {
        $alias ??= Str::before((string) $request->route()?->getName(), '.');
        $module = $alias !== '' ? $this->modules->find($alias) : null;
        if ($module && ! $module['active']) {
            abort(403, "Modul {$module['label']} sedang dinonaktifkan oleh superuser.");
        }

        return $next($request);
    }
}
