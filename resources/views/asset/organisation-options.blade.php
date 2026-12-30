{{-- Kongsi senarai organisasi antara borang aduan dan borang aset. --}}
<optgroup label="Jabatan:">
    @foreach ($organisationDepartments ?? config('departments.list', []) as $jabatan)
        <option value="{{ $jabatan }}" @selected(($selectedOrganisation ?? null) === $jabatan)>
            {{ $jabatan }}
        </option>
    @endforeach
</optgroup>

<optgroup label="Bahagian dan Unit:">
    @foreach (config('departments.asset_units', []) as $unit)
        <option value="{{ $unit }}" @selected(($selectedOrganisation ?? null) === $unit)>
            {{ $unit }}
        </option>
    @endforeach
</optgroup>