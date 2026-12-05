<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One private chat thread per reviewer per loan file. Never shared across users or files.
        Schema::create('file_assistant_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained();
            $t->foreignId('loan_file_id')->constrained('loan_files')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('role', 16); // user | assistant
            $t->text('content');
            $t->json('citations')->nullable();
            $t->boolean('in_scope')->default(true);
            $t->json('usage')->nullable();
            $t->timestamps();
            $t->index(['loan_file_id', 'user_id', 'id']);
            $t->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_assistant_messages');
    }
};
