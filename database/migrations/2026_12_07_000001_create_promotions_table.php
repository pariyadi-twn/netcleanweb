<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table): void {
            $this->metadata($table);
            $table->string('code', 40);
            $table->string('name', 150);
            $table->string('kind', 12);
            $table->bigInteger('value');
            $table->boolean('is_active')->default(true);
            $table->timestampTz('starts_at')->useCurrent();
            $table->timestampTz('ends_at')->nullable();
            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'is_active']);
        });

        DB::statement("ALTER TABLE promotions ADD CONSTRAINT promotions_kind_check CHECK (kind IN ('percent', 'fixed')), ADD CONSTRAINT promotions_value_check CHECK (value > 0 AND (kind <> 'percent' OR value <= 100)), ADD CONSTRAINT promotions_period_check CHECK (ends_at IS NULL OR ends_at > starts_at)");
        DB::statement('ALTER TABLE promotions ENABLE ROW LEVEL SECURITY');
        DB::statement('CREATE POLICY promotions_tenant_scope ON promotions FOR ALL USING (tenant_id = app_current_tenant_id()) WITH CHECK (tenant_id = app_current_tenant_id())');
        DB::statement('REVOKE DELETE ON promotions FROM netclean_runtime');
        DB::statement('GRANT SELECT, INSERT, UPDATE ON promotions TO netclean_runtime');
    }

    public function down(): void
    {
        Schema::dropIfExists('promotions');
    }

    private function metadata(Blueprint $table): void
    {
        $table->id()->generatedAs();
        $table->uuid('public_id')->unique()->default(DB::raw('gen_random_uuid()'));
        $table->timestampTz('created_at')->useCurrent();
        $table->timestampTz('updated_at')->useCurrent();
        $table->bigInteger('version')->default(1);
        $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
        $table->unique(['tenant_id', 'id']);
    }
};
