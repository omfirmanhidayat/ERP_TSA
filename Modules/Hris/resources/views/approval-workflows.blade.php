@php
    use App\Services\ApprovalFlow;
    $layerLabels = [1 => 'Lapis 1', 2 => 'Lapis 2', 3 => 'Lapis 3'];
@endphp
<x-layouts.app title="Alur persetujuan">
    <x-page-head title="Alur persetujuan" meta="Siapa yang memutuskan setiap jenis pengajuan. Perubahan berlaku untuk pengajuan baru. Koreksi absensi selalu diputuskan atasan langsung atau HR." />
    <div class="grid max-w-5xl gap-3">
        @foreach ($types as $type => $label)
            @php
                $workflow = $workflows->get($type);
                $saved = $workflow ? ($steps->get($workflow->id) ?? collect())->pluck('actor')->all() : [];
                $restoring = old('request_type') === $type;
                $mode = $restoring ? old('approval_mode') : ($workflow?->approval_mode ?? 'direct');
                $layers = $restoring ? (array) old('steps') : $saved;
                $fallback = (string) ($restoring ? old('fallback_approver_id') : $workflow?->fallback_approver_id);
                $limit = $restoring ? old('auto_limit') : ($workflow?->auto_limit !== null ? (float) $workflow->auto_limit : null);
                $notice = $restoring ? old('auto_notice_days') : $workflow?->auto_notice_days;
                $chain = match ($workflow?->approval_mode) {
                    'direct' => ['Atasan langsung'],
                    'sequential' => array_map($flow->label(...), $saved),
                    'automatic' => ['Sistem', 'Atasan langsung bila di atas batas'],
                    default => [],
                };
            @endphp
            <form method="POST" action="{{ route('hris.approvals.store') }}" class="panel" data-approval-form>
                @csrf
                <input type="hidden" name="request_type" value="{{ $type }}">
                <div class="panel-head">
                    <h2 class="panel-title">{{ $label }}</h2>
                    <p class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[13px] text-muted">
                        @forelse ($chain as $name)
                            @unless ($loop->first)<x-icon name="right" class="size-3.5" />@endunless<span>{{ $name }}</span>
                        @empty
                            <span class="text-danger">Belum diatur</span>
                        @endforelse
                    </p>
                </div>
                <div class="grid gap-4 p-4">
                    <fieldset class="grid gap-2 sm:grid-cols-3">
                        <legend class="sr-only">Cara persetujuan {{ mb_strtolower($label) }}</legend>
                        @foreach (ApprovalFlow::MODES as $key => [$name, $text])
                            <label class="choice"><input type="radio" name="approval_mode" value="{{ $key }}" class="check mt-0.5 rounded-full!" @checked($mode === $key)><span><b class="block">{{ $name }}</b><span class="text-muted">{{ $text }}</span></span></label>
                        @endforeach
                    </fieldset>

                    <div data-mode="sequential" class="grid gap-3 sm:grid-cols-3" @if ($mode !== 'sequential') hidden @endif>
                        @foreach ($layerLabels as $order => $text)
                            @php
                                $chosen = $layers[$order - 1] ?? '';
                            @endphp
                            <div>
                                <label class="label" for="{{ $type }}-{{ $order }}">{{ $text }}@if ($order > 1) <span class="font-normal text-muted">(opsional)</span>@endif</label>
                                <select id="{{ $type }}-{{ $order }}" name="steps[]" class="input" @if ($order === 1) required @endif @disabled($mode !== 'sequential')>
                                    <option value="">{{ $order === 1 ? 'Pilih penyetuju' : 'Tidak dipakai' }}</option>
                                    @foreach ($actors as $group => $options)
                                        <optgroup label="{{ $group }}">@foreach ($options as $value => $name)<option value="{{ $value }}" @selected($chosen === $value)>{{ $name }}</option>@endforeach</optgroup>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach
                        @if ($restoring && ($errors->has('steps') || $errors->has('steps.*')))<p class="error sm:col-span-3">{{ $errors->first('steps') ?: $errors->first('steps.*') }}</p>@endif
                    </div>

                    <div data-mode="automatic" class="grid gap-3 sm:grid-cols-3" @if ($mode !== 'automatic') hidden @endif>
                        <div>
                            <label class="label" for="{{ $type }}-limit">{{ ['leave' => 'Paling lama (hari kerja)', 'permit' => 'Paling lama (hari kerja)', 'cash_advance' => 'Paling banyak (Rp)', 'overtime' => 'Paling lama (jam)', 'asset' => 'Paling banyak (unit)'][$type] }}</label>
                            @if ($type === 'cash_advance')
                                <input id="{{ $type }}-limit" name="auto_limit" data-money inputmode="numeric" class="input" required value="{{ $limit !== null ? number_format((float) $limit, 0, ',', '.') : '' }}" @disabled($mode !== 'automatic')>
                            @else
                                <input id="{{ $type }}-limit" name="auto_limit" type="number" min="0.5" step="0.5" class="input" required value="{{ $limit }}" @disabled($mode !== 'automatic')>
                            @endif
                            @if ($restoring && $errors->has('auto_limit'))<p class="error">{{ $errors->first('auto_limit') }}</p>@else<p class="hint">Di atas ini, atasan langsung yang memutuskan.</p>@endif
                        </div>
                        @if (in_array($type, ['leave', 'permit'], true))
                            <div>
                                <label class="label" for="{{ $type }}-notice">Diajukan paling lambat <span class="font-normal text-muted">(opsional)</span></label>
                                <div class="flex items-center gap-2"><input id="{{ $type }}-notice" name="auto_notice_days" type="number" min="0" max="90" class="input max-w-20" value="{{ $notice }}" @disabled($mode !== 'automatic')><span class="text-[13px] text-muted">hari sebelumnya</span></div>
                            </div>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-end justify-between gap-3 border-t border-line-2 pt-4">
                        <div class="w-full sm:max-w-md">
                            <label class="label" for="{{ $type }}-fallback">Penyetuju pengganti</label>
                            <select id="{{ $type }}-fallback" name="fallback_approver_id" class="input" required>
                                <option value="">Pilih akun</option>
                                @foreach ($people as $id => $person)<option value="{{ $id }}" @selected($fallback === (string) $id)>{{ $person }}</option>@endforeach
                            </select>
                            @if ($restoring && $errors->has('fallback_approver_id'))<p class="error">{{ $errors->first('fallback_approver_id') }}</p>@else<p class="hint">Dipakai bila karyawan tidak punya atasan, atau ia sendiri penyetujunya.</p>@endif
                        </div>
                        <button class="btn btn-primary">Simpan</button>
                    </div>
                </div>
            </form>
        @endforeach
    </div>
</x-layouts.app>
