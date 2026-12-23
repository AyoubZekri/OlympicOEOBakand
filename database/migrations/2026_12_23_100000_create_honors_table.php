<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The loyalty and encouragement register (سجلّ الوفاء والتحفيز): who was honoured, for what, how and when */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('honors', function (Blueprint $table) {
            $table->id();
            // loyalty (وفاء) | motivation (تحفيز)
            $table->string('kind', 20)->index();
            // A member of the club, or (null) someone from outside; the name is kept if the member is deleted
            $table->boolean('is_member');
            $table->foreignId('individual_id')->nullable()->constrained('individuals')->nullOnDelete();
            $table->string('name');
            // What they gave, and the appreciation they received
            $table->text('contribution');
            $table->string('appreciation');
            // The day itself, or the meeting's (kept if the meeting is deleted)
            $table->date('honored_on')->index();
            $table->foreignId('meeting_id')->nullable()->constrained('department_meetings')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('honors');
    }
};
