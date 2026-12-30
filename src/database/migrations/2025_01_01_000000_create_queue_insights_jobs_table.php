<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('queue_insights_jobs', static function (Blueprint $table): void {
            $table->id();
            $table->string('job_uuid');
            $table->string('job_class');
            $table->string('queue');
            $table->unsignedInteger('attempt');
            $table->string('status', 20);
            $table->unsignedBigInteger('wait_ms')->nullable();
            $table->unsignedBigInteger('duration_ms');
            $table->string('exception_class')->nullable();
            $table->text('exception_message')->nullable();
            $table->timestamps();

            $table->index(['job_class', 'status']);
            $table->index('duration_ms');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('queue_insights_jobs');
    }
};
