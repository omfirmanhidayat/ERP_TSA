@props(['name' => 'project_id', 'value' => null, 'all' => false, 'empty' => 'Tanpa proyek', 'hint' => null, 'inputId' => null, 'flow' => null, 'module' => null])
@php
    $requirements = app(\App\Services\ProjectRequirements::class);
    $required = $flow && $requirements->required($flow);
    $projectOptions = $flow ? $requirements->options($flow) : \App\Models\Project::references(auth()->user(), ! $all, $module);
    $placeholder = $required ? ($projectOptions ? 'Pilih project' : 'Belum ada project yang terbuka') : $empty;
@endphp
@if ($projectOptions || $required)
    <x-field :name="$name" label="Project" :hint="$required && ! $projectOptions ? 'Buka atau tambahkan project sebelum menyimpan.' : $hint" :input-id="$inputId" :optional="! $required" :required-label="$flow === 'employee' && $required">
        <x-select :name="$name" :id="$inputId" :options="$projectOptions" :value="$value" :empty="$placeholder" :required="$required" />
    </x-field>
@endif
