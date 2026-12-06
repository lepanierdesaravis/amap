<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADM-11 : l'administrateur attribue un ou plusieurs référents à chaque producteur
 * (en général un seul). Remplace producers.referent_id ; les attributions existantes sont reprises.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('producer_referent', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['producer_id', 'user_id']);
        });

        DB::table('producers')->whereNotNull('referent_id')->orderBy('id')->each(fn ($p) => DB::table('producer_referent')->insert([
            'producer_id' => $p->id, 'user_id' => $p->referent_id, 'created_at' => now(), 'updated_at' => now(),
        ]));

        Schema::table('producers', fn (Blueprint $table) => $table->dropConstrainedForeignId('referent_id'));
    }

    public function down(): void
    {
        Schema::table('producers', fn (Blueprint $table) => $table->foreignId('referent_id')->nullable()->after('participation')->constrained('users')->nullOnDelete());

        DB::table('producer_referent')->orderBy('id')->each(fn ($row) => DB::table('producers')
            ->where('id', $row->producer_id)->whereNull('referent_id')->update(['referent_id' => $row->user_id]));

        Schema::dropIfExists('producer_referent');
    }
};
