@php
    $children = $byParent->get($position->id, collect());
    $holders = $position->employees->count();
@endphp
<li>
    @include('report::organization._card', [
        'rank' => $position->rank, 'role' => $position->name, 'name' => 'R'.$position->rank.' · '.App\Models\Position::rankLabel($position->rank),
        'note' => $position->is_active ? null : 'Tidak dipakai', 'tooltip' => $position->employees->pluck('full_name')->join(', '),
        'badge' => $holders ?: '–', 'badgeNote' => $holders ? 'orang' : 'kosong', 'children' => $children->isNotEmpty(),
    ])
    @if ($children->isNotEmpty())
        <ul>
            @foreach ($children as $child)
                @include('report::organization._position-node', ['position' => $child])
            @endforeach
        </ul>
    @endif
</li>
