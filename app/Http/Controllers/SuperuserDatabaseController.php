<?php

namespace App\Http\Controllers;

use App\Services\DatabaseBrowser;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The superuser portal's database pages: every table with its rows, and ways to clear out what is no longer needed.
 * Removing is always confirmed, and tables that keep signing in and access working can only be looked at.
 */
class SuperuserDatabaseController extends Controller
{
    public function __construct(private DatabaseBrowser $database) {}

    public function index(Request $request): View
    {
        $search = mb_strtolower(trim((string) $request->query('q')));
        $tables = $this->database->tables();

        return view('superuser.database.index', [
            'groups' => $tables->filter(fn (object $table) => $search === '' || str_contains(mb_strtolower($table->name.' '.$table->label), $search))->groupBy('group'),
            'total' => $tables->count(),
            'rows' => $tables->sum('rows'),
            'size' => $tables->sum('size'),
            'cleanups' => $this->database->cleanups(),
            'search' => $search,
        ]);
    }

    /** The tables and their relations drawn as boxes and lines, as a database tool shows them. */
    public function diagram(): View
    {
        return view('superuser.database.diagram', ['diagram' => $this->database->diagram(), 'groups' => [...array_keys(DatabaseBrowser::GROUPS), 'Lainnya']]);
    }

    public function show(Request $request, string $table): View
    {
        $this->ensureTable($table);
        $columns = $this->database->columns($table);

        return view('superuser.database.show', [
            'table' => $table,
            'label' => $this->database->label($table),
            'columns' => $columns,
            'key' => $this->database->primaryKey($table),
            'rows' => $this->database->rows($table, trim((string) $request->query('q')), $request->query('sort'), (string) $request->query('dir', 'desc')),
            'locked' => $this->database->isLocked($table),
            'emptyable' => $this->database->canEmpty($table),
            'sort' => $request->query('sort'),
            'direction' => $request->query('dir', 'desc') === 'asc' ? 'asc' : 'desc',
        ]);
    }

    public function destroyRows(Request $request, string $table): RedirectResponse
    {
        $this->ensureTable($table);
        $data = $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['required', 'string', 'max:100']], ['ids.required' => 'Centang baris yang ingin dihapus.']);

        $removed = $this->attempt(fn () => $this->database->deleteRows($table, $data['ids']));

        return back()->with('status', "{$removed} baris dihapus dari {$this->database->label($table)}.");
    }

    public function empty(Request $request, string $table): RedirectResponse
    {
        $this->ensureTable($table);
        $request->validate(['confirm' => ['required', 'string']], ['confirm.required' => 'Ketik nama tabel untuk memastikan.']);
        if ($request->input('confirm') !== $table) {
            throw ValidationException::withMessages(['confirm' => "Nama tabel tidak cocok. Ketik {$table} persis seperti tertulis."]);
        }

        $removed = $this->attempt(fn () => $this->database->empty($table));

        return redirect()->route('superuser.database.show', $table)->with('status', "Tabel {$this->database->label($table)} dikosongkan: {$removed} baris dihapus.");
    }

    public function cleanup(string $key): RedirectResponse
    {
        $cleanup = $this->database->cleanups()[$key] ?? abort(404);
        $removed = $this->database->runCleanup($key);

        return back()->with('status', "{$cleanup['title']}: {$removed} baris dibersihkan.");
    }

    private function ensureTable(string $table): void
    {
        abort_unless($this->database->exists($table), 404, 'Tabel tidak ditemukan.');
    }

    /** @param  callable(): int  $remove */
    private function attempt(callable $remove): int
    {
        try {
            return $remove();
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['ids' => $exception->getMessage()]);
        }
    }
}
