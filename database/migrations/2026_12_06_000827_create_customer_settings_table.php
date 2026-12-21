
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('repeat_min_purchases')
                  ->default(10);
            $table->timestamps();
        });

        // Create the single settings record.
        DB::table('customer_settings')->insert([
            'id' => 1,
            'repeat_min_purchases' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_settings');
    }
};
