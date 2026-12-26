<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_additional_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignId('document_type_id')->constrained('document_types');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unique(['document_id', 'document_type_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_additional_types');
    }
};
