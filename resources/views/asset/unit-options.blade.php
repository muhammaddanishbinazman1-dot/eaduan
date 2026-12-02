@php($assetUnits = config('departments.asset_units', []))
<option value="">{{ $assetUnits === [] ? 'Tiada unit bahagian' : 'Pilih Unit Bahagian' }}</option>
@foreach ($assetUnits as $unit)
    <option value="{{ $unit }}" @selected(($selectedUnit ?? null) === $unit)>{{ $unit }}</option>
@endforeach
