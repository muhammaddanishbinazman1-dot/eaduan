{{-- Guna untuk tindakan yang mengubah data aset, seperti Simpan atau Padam.
    $label ialah teks butang. $extraClass boleh ditambah, contohnya staff-delete.
    JavaScript mencari data-asset-submit untuk memaparkan tanda sedang diproses. --}}
<button type="submit" class="urus-btn{{ empty($extraClass) ? '' : ' '.$extraClass }}" data-asset-submit>{{ $label }}</button>
