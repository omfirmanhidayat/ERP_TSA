<x-field name="name" :label="$withKind ? 'Nama jadwal' : 'Nama milestone'"><x-input name="name" :value="$entry?->name" maxlength="120" required /></x-field>
@if ($withKind)
    <x-field name="kind" label="Jenis jadwal"><x-select name="kind" :options="\App\Services\ProjectSchedule::KINDS" :value="$entry?->kind ?? 'task'" required /></x-field>
    <x-field name="starts_on" label="Tanggal mulai" hint="Wajib untuk jenis Pekerjaan."><x-input name="starts_on" type="date" :value="$entry?->starts_on" /></x-field>
@endif
<x-field name="due_on" label="Tanggal target"><x-input name="due_on" type="date" :value="$entry?->due_on" required /></x-field>
