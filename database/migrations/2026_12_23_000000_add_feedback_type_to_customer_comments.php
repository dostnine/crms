<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What kind of feedback a comment is, as the client (or an admin reviewing it)
 * says. Comments from before this have no type: they keep the is_complaint
 * they were saved with until an admin sorts them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_comments', function (Blueprint $table) {
            $table->string('feedback_type', 20)->nullable()->after('is_complaint');
        });

        // Every review of a comment: what it was, what it became, by whom.
        Schema::create('comment_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_comment_id')->constrained('customer_comments')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->string('old_type', 20)->nullable();
            $table->boolean('old_is_complaint');
            $table->string('new_type', 20);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comment_reviews');
        Schema::table('customer_comments', function (Blueprint $table) {
            $table->dropColumn('feedback_type');
        });
    }
};
