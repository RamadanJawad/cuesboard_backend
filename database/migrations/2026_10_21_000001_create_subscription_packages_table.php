<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('subscription_packages', function (Blueprint $table) {
            $table->id();
            $table->string('group_key', 40);
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2);
            $table->string('duration_unit', 10);
            $table->unsignedInteger('duration_value');
            $table->boolean('is_trial')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['group_key', 'sort_order', 'id'], 'subscription_packages_group_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_packages');
    }
};
