<x-layouts.app title="Pengaturan Project">
    <x-page-head title="Pengaturan Project" meta="Tentukan formulir operasional yang wajib mencatat project." />
    <form method="POST" action="{{ route('superuser.project-options.update') }}" class="panel">
        @csrf @method('PUT')
        <div class="panel-head"><h2 class="panel-title">Pilihan project pada formulir</h2></div>
        <div class="divide-y divide-line-2">
            @foreach (\App\Services\ProjectRequirements::FORMS as $key => [$module, $label])
                <div class="grid items-center gap-3 px-4 py-4 sm:grid-cols-[minmax(0,1fr)_12rem]">
                    <label for="project_mode_{{ $key }}">
                        <span class="block text-sm font-semibold">{{ $module }}</span>
                        <span class="text-sm text-muted">{{ $label }}</span>
                    </label>
                    <x-select :name="'modes['.$key.']'" :id="'project_mode_'.$key" :options="['required' => 'Wajib', 'optional' => 'Opsional']" :value="$settings->mode($key)" required />
                </div>
            @endforeach
        </div>
        <div class="flex justify-end border-t border-line-2 p-4">
            <button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan pengaturan</button>
        </div>
    </form>
</x-layouts.app>
