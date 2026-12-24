<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Account requesters and their users:
 * - users.requester_id: the requester a user belongs to (set when their
 *   account request is approved; the admin can move them to another one);
 * - account_requests.kind: "user" (a new user with a mailbox) or "mailbox"
 *   (one more mailbox for a user the requester already has);
 * - email_templates.shared_from_id / shared_by: a copy a requester shared.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('requester_id')->nullable()->after('role')->constrained('users')->nullOnDelete();
        });

        Schema::table('account_requests', function (Blueprint $table) {
            $table->string('kind', 20)->default('user')->after('id')->index(); // user | mailbox
            $table->foreignId('email_account_id')->nullable()->after('user_id')->constrained()->nullOnDelete(); // the mailbox it created
        });

        Schema::table('email_templates', function (Blueprint $table) {
            $table->foreignId('shared_from_id')->nullable()->after('user_id')->constrained('email_templates')->nullOnDelete();
            $table->foreignId('shared_by')->nullable()->after('shared_from_id')->constrained('users')->nullOnDelete();
        });

        // Users created from approved requests belong to the requester who asked for them.
        DB::table('account_requests')
            ->where('status', 'approved')
            ->whereNotNull('user_id')
            ->orderBy('id')
            ->get(['user_id', 'requested_by'])
            ->each(fn ($row) => DB::table('users')
                ->where('id', $row->user_id)
                ->whereNull('requester_id')
                ->where('id', '!=', $row->requested_by)
                ->update(['requester_id' => $row->requested_by]));
    }

    public function down(): void
    {
        Schema::table('email_templates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shared_by');
            $table->dropConstrainedForeignId('shared_from_id');
        });

        Schema::table('account_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('email_account_id');
            $table->dropIndex(['kind']);
            $table->dropColumn('kind');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('requester_id');
        });
    }
};
