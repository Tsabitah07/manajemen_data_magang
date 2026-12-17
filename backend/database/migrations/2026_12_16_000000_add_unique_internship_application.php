<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('internship_applications', function (Blueprint $table) {
            $table->unique(
                ['internship_id', 'student_id'],
                'unique_application_per_internship_student',
            );
        });
    }

    public function down(): void
    {
        Schema::table('internship_applications', function (Blueprint $table) {
            $table->dropForeign(['internship_id']);
            $table->dropForeign(['student_id']);
            $table->dropUnique('unique_application_per_internship_student');

            $table->foreign('internship_id')->references('id')->on('internships')->onDelete('cascade');
            $table->foreign('student_id')->references('id')->on('users')->onDelete('cascade');
        });
    }
};
