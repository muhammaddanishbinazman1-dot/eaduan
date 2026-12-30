<?php

namespace App\Queries;

use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ComplaintIndexQuery
{
    public const SORTABLE_COLUMNS = [
        'id' => 'c.c_ID',
        'title' => 'c.c_title',
        'asset' => 'c.asset_ID',
        'date' => 'c.c_date',
        'status' => 'm.m_status',
    ];

    public function paginate(
        string $carian,
        string $statusFilter,
        string $sortDirection,
        int $rekodSetiapMuka,
        int $goto,
        string $tahunDipilih = 'all',
        ?string $sortBy = null,
    ): LengthAwarePaginator {
        $driver = DB::connection()->getDriverName();
        $tarikhFormatSearch = $driver === 'sqlite'
            ? "strftime('%d/%m/%Y', c.c_date)"
            : "DATE_FORMAT(c.c_date, '%d/%m/%Y')";
        $idAduan = preg_match('/^AD-(\d+)$/i', $carian, $padananId)
            ? (int) $padananId[1]
            : null;

        // Cari dan tapis aduan bersama maklumat aset dan penyelenggaraan.
        $complaintQuery = DB::table('complaint as c')
            ->leftJoin('asset as a', 'c.asset_ID', '=', 'a.asset_ID')
            ->leftJoin('maintenance as m', function (JoinClause $join): void {
                // Pilih rekod terkini bagi aduan dan aset yang sama sebelum menapis senarai.
                $join->where('m.m_ID', '=', DB::table('maintenance as latest_m')
                    ->selectRaw('MAX(latest_m.m_ID)')
                    ->whereColumn('latest_m.c_ID', 'c.c_ID')
                    ->whereColumn('latest_m.asset_ID', 'c.asset_ID'));
            })
            ->leftJoin('staff as s', 's.Staff_ID', '=', 'm.Staff_ID')
            ->select(
                'c.*',
                'a.asset_name',
                'a.asset_category',
                'm.m_ID as maintenance_id',
                'm.m_status',
                'm.m_date',
                'm.m_cost',
                DB::raw('(SELECT schedule.scheduled_date_to FROM maintenance_status_history AS schedule WHERE schedule.maintenance_id = m.m_ID AND schedule.scheduled_date_to IS NOT NULL ORDER BY schedule.id DESC LIMIT 1) AS scheduled_date'),
                's.Staff_Name as juruteknik'
            )
            ->when($carian !== '', function ($query) use ($carian, $tarikhFormatSearch, $idAduan) {
                $query->where(function ($where) use ($carian, $tarikhFormatSearch, $idAduan) {
                    $where->where('c.c_title', 'like', "%{$carian}%")
                        ->orWhere('c.nama', 'like', "%{$carian}%")
                        ->orWhere('c.department', 'like', "%{$carian}%")
                        ->orWhere('c.c_description', 'like', "%{$carian}%")
                        ->orWhere('c.asset_ID', 'like', "%{$carian}%")
                        ->orWhere('a.asset_name', 'like', "%{$carian}%")
                        ->orWhereRaw("COALESCE(m.m_status, 'Baru') LIKE ?", ["%{$carian}%"])
                        ->orWhere('s.Staff_Name', 'like', "%{$carian}%")
                        ->orWhereRaw('CAST(c.c_ID AS CHAR) LIKE ?', ["%{$carian}%"])
                        ->orWhereRaw('CAST(c.c_date AS CHAR) LIKE ?', ["%{$carian}%"])
                        ->orWhereRaw("{$tarikhFormatSearch} LIKE ?", ["%{$carian}%"]);

                    if ($idAduan !== null) {
                        $where->orWhere('c.c_ID', $idAduan);
                    }
                });
            });

        if ($statusFilter === 'new') {
            $complaintQuery->where(function ($query): void {
                $query->whereNull('m.m_status')->orWhere('m.m_status', 'Baru');
            });
        } elseif ($statusFilter === 'processing') {
            $complaintQuery->whereIn('m.m_status', ['Akan dijadualkan', 'Dalam Proses Penyelenggaraan', 'Dalam Proses Gantian']);
        } elseif ($statusFilter === 'completed') {
            $complaintQuery->where('m.m_status', 'Selesai');
        }

        // Tapis ikut julat tarikh satu tahun. "all" memaparkan semua, termasuk aduan tanpa tarikh.
        if ($tahunDipilih !== 'all') {
            $complaintQuery
                ->where('c.c_date', '>=', $tahunDipilih.'-01-01')
                ->where('c.c_date', '<', ((int) $tahunDipilih + 1).'-01-01');
        }
        $muka = null;

        // Kira baris sebelum aduan sasaran mengikut susunan nombor yang sama dengan jadual.
        if ($goto > 0 && DB::table('complaint')->where('c_ID', $goto)->exists()) {
            $operatorSebelum = $sortDirection === 'desc' ? '>' : '<';
            $posisi = (clone $complaintQuery)->where('c.c_ID', $operatorSebelum, $goto)->count();
            $muka = intdiv($posisi, $rekodSetiapMuka) + 1;
        }

        $sortColumn = self::SORTABLE_COLUMNS[$sortBy] ?? null;

        if ($sortBy === 'status') {
            
        // Status di luar aliran biasa kekal di bahagian akhir untuk kedua-dua arah.
        $outsideWorkflowRank = $sortDirection === 'desc' ? 0 : 6;

       $complaintQuery->orderBy(DB::raw("
          CASE COALESCE(m.m_status, 'Baru')
            WHEN 'Baru' THEN 1
            WHEN 'Akan dijadualkan' THEN 2
            WHEN 'Dalam Proses Penyelenggaraan' THEN 3
            WHEN 'Dalam Proses Gantian' THEN 4
            WHEN 'Selesai' THEN 5
            ELSE {$outsideWorkflowRank}
            END
      "), $sortDirection);
   } elseif ($sortColumn !== null) {
      $complaintQuery->orderBy($sortColumn, $sortDirection);
}

        // ID membezakan rekod apabila nilai lajur yang disusun sama.
        return $complaintQuery
            ->orderBy('c.c_ID', $sortDirection)
            ->paginate($rekodSetiapMuka, ['*'], 'page', $muka)
            ->appends(['q' => $carian, 'status' => $statusFilter])
            ->appends($sortDirection === 'desc' ? ['sort' => 'desc'] : [])
            ->appends($sortColumn !== null ? ['sort_by' => $sortBy] : [])
            ->appends($tahunDipilih !== 'all' ? ['year' => $tahunDipilih] : [])
            ->appends($rekodSetiapMuka !== 10 ? ['per_page' => $rekodSetiapMuka] : []);

    }

    /**
     * Senarai tahun dari aduan terawal hingga tahun semasa.
     * Tahun baharu ditambah sendiri apabila kalendar bertukar.
     *
     * @return list<int>
     */
    public function availableYears(): array
    {
        $tahunSemasa = now()->year;
        $tarikhTerlama = DB::table('complaint')->min('c_date');
        $tahunPertama = $tarikhTerlama !== null
            ? min((int) date('Y', strtotime($tarikhTerlama)), $tahunSemasa)
            : $tahunSemasa;

        return range($tahunPertama, $tahunSemasa);
    }
}
