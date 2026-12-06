<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pastille du producteur dans le calendrier adhérent (sinon celle de son premier produit).
        Schema::table('producers', function (Blueprint $table) {
            $table->string('icon', 40)->nullable()->after('labels');
            $table->string('icon_color', 20)->nullable()->after('icon');
        });
    }

    public function down(): void
    {
        Schema::table('producers', function (Blueprint $table) {
            $table->dropColumn(['icon', 'icon_color']);
        });
    }
};
