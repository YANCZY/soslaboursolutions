<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_notification_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('email_enabled')->default(false);
            $table->boolean('send_to_client_admins')->default(false);
            $table->boolean('send_to_specific_emails')->default(false);
            $table->json('specific_emails')->nullable();
            $table->boolean('cc_enabled')->default(false);
            $table->json('cc_emails')->nullable();
            $table->timestamps();
        });

        DB::table('approval_notification_settings')->insert([
            'id' => 1,
            'email_enabled' => false,
            'send_to_client_admins' => false,
            'send_to_specific_emails' => false,
            'specific_emails' => json_encode([]),
            'cc_enabled' => false,
            'cc_emails' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_notification_settings');
    }
};
