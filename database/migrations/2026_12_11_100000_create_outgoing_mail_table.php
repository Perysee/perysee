<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The outgoing e-mail queue (ADR 016): one row per message, sent a few at a time by the tick under an hourly cap.
     * A row holds a declared type and its JSON data, never a serialized PHP object nor a credential. Additive and
     * safe to run again.
     */
    public function up(): void
    {
        if (Schema::hasTable('outgoing_mail')) {
            return;
        }
        Schema::create('outgoing_mail', function (Blueprint $table): void {
            $table->id();
            $table->string('recipient', 254);
            $table->string('type', 80);
            $table->json('payload');
            $table->string('module', 40);
            $table->string('status', 16)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('next_attempt_at')->nullable();
            // A category of MailNotSent (connection, authentication…), never a server answer.
            $table->string('last_error', 32)->nullable();
            $table->string('idempotency_key', 191)->nullable()->unique();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'next_attempt_at']);
            $table->index('sent_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outgoing_mail');
    }
};
