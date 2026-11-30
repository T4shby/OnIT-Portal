<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gdap_relationships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('customer_tenant_id', 64)->nullable()->index();
            $table->string('relationship_id', 128)->unique();
            $table->string('display_name', 120);
            $table->string('status', 40)->index();
            $table->string('duration', 32)->nullable();
            $table->string('auto_extend_duration', 32)->nullable();
            $table->timestamp('created_at_graph')->nullable();
            $table->timestamp('activated_at_graph')->nullable();
            $table->timestamp('end_at_graph')->nullable()->index();
            $table->string('etag', 255)->nullable();
            $table->json('roles_json')->nullable();
            $table->json('access_assignments_json')->nullable();
            $table->string('approval_url', 512)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->index(['client_id', 'status']);
        });

        Schema::create('gdap_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_tenant_id', 64)->nullable()->index();
            $table->string('relationship_id', 128)->nullable()->index();
            $table->string('action', 64)->index();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40)->nullable();
            $table->json('request_summary')->nullable();
            $table->json('response_summary')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gdap_audit_logs');
        Schema::dropIfExists('gdap_relationships');
    }
};
