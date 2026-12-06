{{-- Employees still missing a site or a shift, with a form to assign them all at once. --}}
@if ($employees->isNotEmpty())
    <section class="panel mb-3 border-amber/50" id="belum-ditugaskan">
        <div class="panel-head bg-amber-soft">
            <h2 class="panel-title flex items-center gap-2 text-amber-ink"><x-icon name="warn" class="size-4" />{{ $employees->count() }} karyawan aktif {{ $title }}</h2>
            <span class="text-[13px] text-amber-ink">{{ $hint }}</span>
        </div>
        <form method="POST" action="{{ $action }}" class="p-4">
            @csrf
            <div class="grid max-h-72 gap-x-4 overflow-y-auto sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($employees as $employee)
                    <label class="flex cursor-pointer items-center gap-3 rounded px-2 py-1.5 text-[13px] hover:bg-mist">
                        <input type="checkbox" class="check" name="employee_ids[]" value="{{ $employee->id }}" @checked(in_array((string) $employee->id, (array) old('employee_ids', []), true))>
                        <span class="min-w-0"><b class="block truncate">{{ $employee->full_name }}</b><span class="block truncate text-xs text-muted">{{ $employee->position?->name ?? $employee->job_title ?? 'Tanpa jabatan' }} · {{ $employee->unit?->name ?? 'Tanpa unit' }}</span></span>
                    </label>
                @endforeach
            </div>
            @error('employee_ids')<p class="error">{{ $message }}</p>@enderror
            <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-line-2 pt-3">
                <label class="text-[13px] text-muted" for="{{ $field }}-unassigned">{{ $label }}</label>
                <select id="{{ $field }}-unassigned" name="{{ $field }}" required class="input input-sm w-auto max-w-72">
                    <option value="">Pilih</option>
                    @foreach ($options as $id => $name)<option value="{{ $id }}" @selected((string) old($field) === (string) $id)>{{ $name }}</option>@endforeach
                </select>
                <button class="btn btn-primary">{{ $button }}</button>
                @error($field)<p class="error">{{ $message }}</p>@enderror
            </div>
        </form>
    </section>
@endif
