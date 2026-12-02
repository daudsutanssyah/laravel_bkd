<?php

namespace Database\Seeders;

use App\Models\Absensi;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class AbsensiSeeder extends Seeder
{
    public function run(): void
    {
        $users    = User::pluck('id');
        $statuses = ['H', 'I', 'TK'];
        $start    = Carbon::now()->startOfMonth();
        $end      = Carbon::now()->endOfMonth();

        $dates = [];
        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            if (!$date->isWeekend()) {
                $dates[] = $date->toDateString();
            }
        }

        $rows = [];
        $now  = now();

        foreach ($users as $userId) {
            foreach ($dates as $tanggal) {
                $rows[] = [
                    'user_id'    => $userId,
                    'tanggal'    => $tanggal,
                    'status'     => $statuses[array_rand($statuses)],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            Absensi::insert($chunk);
        }
    }
}
