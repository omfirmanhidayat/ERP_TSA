{{-- Search, unit and position fields shared by the HR reports; the page supplies the surrounding form. --}}
<label class="relative w-full sm:w-56"><span class="sr-only">Cari karyawan</span><x-icon name="search" class="absolute top-2.5 left-3 size-4 text-muted" /><input name="q" type="search" value="{{ request('q') }}" placeholder="Nama atau NIP" class="input input-sm pl-9"></label>
<select name="unit" aria-label="Unit" class="input input-sm w-auto max-w-44">
    <option value="">Semua unit</option>
    @foreach ($units as $id => $name)<option value="{{ $id }}" @selected((string) request('unit') === (string) $id)>{{ $name }}</option>@endforeach
</select>
<select name="position" aria-label="Jabatan" class="input input-sm w-auto max-w-48">
    <option value="">Semua jabatan</option>
    @foreach ($positions as $id => $name)<option value="{{ $id }}" @selected((string) request('position') === (string) $id)>{{ $name }}</option>@endforeach
</select>
