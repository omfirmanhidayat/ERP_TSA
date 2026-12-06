<x-layouts.app :title="'Absensi '.$employee->full_name">
    <div class="panel mx-auto max-w-md">@include('hris::attendance._detail', ['standalone' => true])</div>
</x-layouts.app>
