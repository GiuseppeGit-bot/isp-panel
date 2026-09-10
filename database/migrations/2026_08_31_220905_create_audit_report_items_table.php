<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Un rigo per ogni elemento curabile di un report Audit (un PC Zabbix, un
 * suo problema, un dominio controllato via SSL/DNS, un IP controllato per
 * blacklist) - la checklist mostrata nella pagina di revisione. 'included'
 * di default true: chi non tocca nulla ottiene esattamente il report che
 * il bot avrebbe generato da solo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_report_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_report_id')->constrained()->cascadeOnDelete();

            // zabbix_host | zabbix_problem | ssl | dns | ip
            $table->string('category');

            // Identifica in modo stabile l'elemento dentro al JSON "findings"
            // del report (es. "zb:0:10084" per il PC con hostid 10084 nella
            // sede all'indice 0, "ssl:example.com" per il controllo SSL su
            // quel dominio) - usata sia per esplodere le righe sia, al
            // contrario, per filtrare "findings" quando il bot chiede il
            // report approvato da inviare.
            $table->string('item_key');

            // Solo per zabbix_problem: l'item_key del suo PC (zabbix_host),
            // per poter escludere subito tutti i problemi di un PC tolto
            // dal report senza dover disattivare ogni problema singolarmente.
            $table->string('parent_key')->nullable();

            $table->string('label');
            $table->string('detail')->nullable();
            $table->boolean('included')->default(true);
            $table->timestamps();

            $table->unique(['audit_report_id', 'item_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_report_items');
    }
};
