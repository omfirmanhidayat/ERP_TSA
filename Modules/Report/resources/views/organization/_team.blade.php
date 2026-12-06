{{-- People with no one under them, grouped by position in one box. --}}
@php
    $groups = $members->groupBy(fn ($member) => $member->position_id ?? 'none');
    $rank = min(max((int) ($members->max(fn ($member) => $member->position?->rank ?? 7)), 1), 7);
@endphp
<li>
    <div class="org-team org-r{{ $rank }}">
        @foreach ($groups as $group)
            @php $first = $group->first(); @endphp
            <p class="org-team-head"><span>{{ $first->position?->name ?? $first->job_title ?? 'Tanpa jabatan' }}</span><span class="num">{{ $group->count() }} orang</span></p>
            <div @class(['org-team-list', 'org-team-2' => $group->count() > 12])>
                @foreach ($group as $member)
                    <a href="{{ route('report.structure.employees', ['employee' => $member->id]) }}" class="org-chip" title="{{ collect([$member->employee_number, $member->unit?->name])->filter()->join(' · ') }}">
                        @if ($member->photo_path)
                            <img src="{{ route('employees.photo', ['employee' => $member->id, 'v' => substr(md5($member->photo_path), 0, 8)]) }}" alt="" loading="lazy">
                        @else
                            <span aria-hidden="true">{{ $member->initials() }}</span>
                        @endif
                        <b>{{ $member->full_name }}</b>
                    </a>
                @endforeach
            </div>
        @endforeach
    </div>
</li>
