<?php

namespace App\Http\Controllers;

use App\Services\ReportMailer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** 📧 ඊමේල් panel: who gets the day-end report, bill copies and printed-bill change alerts */
class ReportEmailController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'emails' => ReportMailer::recipients(),
            'using_defaults' => ReportMailer::usingDefaults(),
            'ready' => ReportMailer::hasTable(),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'emails' => 'present|array|max:20',
            'emails.*' => 'required|email:rfc|max:190',
        ]);
        if (!ReportMailer::hasTable()) {
            return response()->json(['message' => 'Run the migrations first (report_email_recipients table missing)'], 500);
        }
        $emails = array_values(array_unique(array_map(fn ($e) => strtolower(trim($e)), $validated['emails'])));

        DB::transaction(function () use ($emails) {
            DB::table('report_email_recipients')->delete();
            foreach ($emails as $email) {
                DB::table('report_email_recipients')->insert(['email' => $email, 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        return $this->index();
    }

    /** Sends a short test email now, so a wrong address or mail setting shows at once */
    public function test(): JsonResponse
    {
        try {
            ReportMailer::send(
                '✅ ' . ReportMailer::shopName() . ' – පරීක්ෂණ ඊමේල්',
                'emails.test-mail',
                ['recipients' => ReportMailer::recipients()],
                true
            );
            return response()->json(['ok' => true, 'message' => 'Test email sent to ' . implode(', ', ReportMailer::recipients())]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => 'Email could not be sent: ' . $e->getMessage()], 500);
        }
    }
}
