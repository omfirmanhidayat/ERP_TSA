@php
    $seen = [...($seen ?? []), $employee->id];
    $kids = fn ($person) => $byManager->get($person->id, collect())->reject(fn ($child) => in_array($child->id, $seen, true) || $child->id === $person->id);
    $children = $kids($employee)->sortBy(fn ($child) => [$child->position?->rank ?? App\Models\Position::LOWEST_RANK + 1, $child->full_name])->values();
    [$leaders, $leaves] = $children->partition(fn ($child) => $kids($child)->isNotEmpty());
@endphp
<li>
    @include('report::organization._card', [
        'rank' => $employee->position?->rank ?? 7, 'role' => $employee->position?->name ?? $employee->job_title ?? 'Tanpa jabatan',
        'name' => $employee->full_name, 'person' => $employee, 'href' => route('report.structure.employees', ['employee' => $employee->id]),
        'note' => $children->isNotEmpty() ? $children->count().' bawahan' : null, 'tooltip' => collect([$employee->employee_number, $employee->unit?->name])->filter()->join(' · '),
        'children' => $children->isNotEmpty(),
    ])
    @if ($children->isNotEmpty())
        <ul>
            @foreach ($leaders as $child)
                @include('report::organization._employee-node', ['employee' => $child, 'seen' => $seen])
            @endforeach
            {{-- More than three people with no one under them: one box of names instead of a wide row of cards. --}}
            @if ($leaves->count() > 3)
                @include('report::organization._team', ['members' => $leaves->values()])
            @else
                @foreach ($leaves as $child)
                    @include('report::organization._employee-node', ['employee' => $child, 'seen' => $seen])
                @endforeach
            @endif
        </ul>
    @endif
</li>
