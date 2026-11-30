<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('intranet_app_bestellungen_historie', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('legacy_id')->unique('iab_hist_legacy_uq');
            $table->string('nummer')->nullable()->index('iab_hist_nummer_idx');
            $table->string('status')->index('iab_hist_status_idx');
            $table->string('typ')->nullable();
            $table->unsignedSmallInteger('haushaltsjahr');
            $table->timestamp('erfasst_am')->nullable()->index('iab_hist_erfasst_idx');
            $table->timestamp('abgeschlossen_am')->nullable();
            $table->string('kostenstelle')->nullable()->index('iab_hist_kst_idx');
            $table->string('lieferantennummer')->nullable()->index('iab_hist_lief_idx');
            $table->unsignedInteger('legacy_user_id')->nullable()->index('iab_hist_luser_idx');
            $table->unsignedInteger('legacy_besteller_id')->nullable();
            $table->unsignedInteger('legacy_freigeber_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users', indexName: 'iab_hist_user_fk')->nullOnDelete();
            $table->json('gruppen')->nullable();
            $table->json('kontierung')->nullable();
            $table->decimal('betrag', 14, 2)->default(0);
            $table->unsignedInteger('positionen_anzahl')->default(0);
            $table->timestamps();

            $table->index(['haushaltsjahr', 'status', 'typ'], 'iab_hist_jahr_stat_typ_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('intranet_app_bestellungen_historie');
    }
};
