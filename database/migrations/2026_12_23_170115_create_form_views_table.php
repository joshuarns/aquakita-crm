<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Impresiones (vistas) de los formularios web, agregadas por día y por página
 * de origen. Sirven para calcular la tasa de conversión y de rebote: cuántos
 * de los que vieron el formulario enviaron datos y cuántos no.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('lead_form_id')->constrained()->cascadeOnDelete();
            // URL de la página donde está incrustado el formulario. '' = desconocida,
            // para que el índice único deduplique también ese caso (NULL no lo haría).
            $table->string('landing', 250)->default('');
            $table->date('day');
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();

            $table->unique(['lead_form_id', 'landing', 'day']);
            $table->index('company_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_views');
    }
};
