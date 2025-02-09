<?php

namespace Database\Seeders;

use App\Models\QuotationRevision;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class QuotationSeed extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $quotation_revisions = QuotationRevision::all();

        foreach($quotation_revisions as $revision) {
            $revision->update([
                'delivery_duration' => $revision->delivery_duration ?? '45 Hari',
                'offer_applies' => $revision->offer_applies ?? '2 Minggu',
                'type_of_work' => $revision->type_of_work ?? 'Unit Price, Sesuai dengan lingkup Pekerjaan',
                'termin_payment' => $revision->termin_payment ?? 'DP 40%, MOS 60%',
            ]);
        }
    }
}
