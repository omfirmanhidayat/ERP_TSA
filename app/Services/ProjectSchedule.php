<?php

namespace App\Services;

use App\Models\Project;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProjectSchedule
{
    public const KINDS = ['milestone' => 'Milestone', 'task' => 'Pekerjaan', 'event' => 'Agenda'];

    public function rows(Project $project): Builder
    {
        return DB::table('project_milestones')->where('project_id', $project->id);
    }

    public function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['sometimes', 'required', Rule::in(array_keys(self::KINDS))],
            'starts_on' => ['nullable', 'required_if:kind,task', 'date_format:Y-m-d'],
            'due_on' => ['required', 'date_format:Y-m-d', ...($request->filled('starts_on') ? ['after_or_equal:starts_on'] : [])],
        ], [
            'starts_on.required_if' => 'Isi tanggal mulai untuk pekerjaan.',
            'due_on.after_or_equal' => 'Tanggal target harus sama dengan atau sesudah tanggal mulai.',
        ]);

        return $data + ['starts_on' => null, 'kind' => 'milestone'];
    }

    public function timeline(Project $project): array
    {
        return [
            'milestones' => $this->rows($project)->orderByRaw('COALESCE(starts_on, due_on)')->orderBy('due_on')->orderBy('id')->paginate(20)->withQueryString(),
        ];
    }

    public function gantt(Request $request, Project $project): array
    {
        $month = $this->requestedMonth($request);
        $entries = $this->rows($project)->whereIn('kind', ['task', 'milestone']);
        $first = CarbonImmutable::parse(min(array_filter([$project->starts_on->toDateString(), (clone $entries)->min('starts_on'), (clone $entries)->min('due_on')])));
        $last = CarbonImmutable::parse(max(array_filter([$project->starts_on->toDateString(), $project->ends_on?->toDateString(), (clone $entries)->max('due_on')])));
        $from = $month ?? $first;
        $to = $month?->endOfMonth()->startOfDay() ?? $last;
        $length = (int) $from->diffInDays($to) + 1;

        $plot = $this->overlapping($entries, $from, $to)
            ->orderByRaw('COALESCE(starts_on, due_on)')->orderBy('due_on')->orderBy('id')->paginate(25)->withQueryString();
        $plot->through(function (object $row) use ($from, $to, $length): object {
            $start = CarbonImmutable::parse($row->starts_on ?? $row->due_on)->max($from);
            $end = CarbonImmutable::parse($row->due_on)->min($to);
            $row->offset = 100 * $from->diffInDays($start) / $length;
            $row->width = 100 * ($start->diffInDays($end) + 1) / $length;

            return $row;
        });

        $tickCount = min($length, 5);
        $ticks = collect(range(0, $tickCount - 1))->map(fn (int $step) => $from->addDays((int) round(($length - 1) * $step / max(1, $tickCount - 1))));

        return compact('month', 'from', 'to', 'plot', 'ticks');
    }

    public function calendar(Request $request, Project $project): array
    {
        $today = CarbonImmutable::today();
        $anchor = $today->max(CarbonImmutable::parse($project->starts_on));
        if ($project->ends_on) {
            $anchor = $anchor->min(CarbonImmutable::parse($project->ends_on));
        }
        $month = $this->requestedMonth($request) ?? $anchor->startOfMonth();
        $end = $month->endOfMonth()->startOfDay();
        $entries = $this->overlapping($this->rows($project), $month, $end)->orderBy('due_on')->orderBy('id')->get();
        $events = $entries->flatMap(function (object $row) use ($month, $end): array {
            if ($row->kind === 'event') {
                return [[max($row->starts_on ?? $row->due_on, $month->toDateString()), $row->name, $row->kind, $row->id]];
            }

            $events = [];
            if ($row->starts_on && $row->starts_on < $row->due_on && $row->starts_on >= $month->toDateString()) {
                $events[] = [$row->starts_on, 'Mulai · '.$row->name, $row->kind, $row->id];
            }
            if ($row->due_on <= $end->toDateString()) {
                $events[] = [$row->due_on, 'Target · '.$row->name, $row->kind, $row->id];
            }

            return $events;
        });
        $events->push([$project->starts_on->toDateString(), 'Project dimulai', 'milestone', null]);
        if ($project->ends_on) {
            $events->push([$project->ends_on->toDateString(), 'Target selesai project', 'milestone', null]);
        }
        $eventsByDay = $events->filter(fn (array $item) => $item[0] >= $month->toDateString() && $item[0] <= $end->toDateString())
            ->sortBy(0)->groupBy(0);

        $starts = $month->startOfWeek(CarbonInterface::MONDAY);
        $ends = $end->endOfWeek(CarbonInterface::SUNDAY)->startOfDay();
        $weeks = collect(range(0, (int) $starts->diffInDays($ends)))->map(fn (int $offset) => $starts->addDays($offset))->chunk(7);

        return compact('month', 'eventsByDay', 'weeks', 'today');
    }

    private function requestedMonth(Request $request): ?CarbonImmutable
    {
        $value = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? null;

        return $value ? CarbonImmutable::createFromFormat('!Y-m', $value) : null;
    }

    private function overlapping(Builder $entries, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $entries->where('due_on', '>=', $from->toDateString())
            ->whereRaw('COALESCE(starts_on, due_on) <= ?', [$to->toDateString()]);
    }
}
