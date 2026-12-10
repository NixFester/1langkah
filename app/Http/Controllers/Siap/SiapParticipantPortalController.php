<?php

namespace App\Http\Controllers\Siap;

use App\Http\Controllers\Controller;
use App\Models\SiapAttempt;
use App\Models\SiapParticipant;
use App\Models\SiapSessionParticipant;
use App\Services\Siap\SiapParticipantAuthService;
use App\Services\SiapAssessmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SiapParticipantPortalController extends Controller
{
    public function __construct(
        private SiapParticipantAuthService $participantAuth,
        private SiapAssessmentService $assessmentService
    ) {}

    public function portal(Request $request): View
    {
        /** @var SiapParticipant $participant */
        $participant = $request->attributes->get('siapParticipant')
            ?? $this->participantAuth->currentParticipant();

        $assignments = SiapSessionParticipant::with(['session.assessment', 'attempt'])
            ->where('siap_participant_id', $participant->id)
            ->latest('id')
            ->get();

        $sharedAttempts = SiapAttempt::with(['assessment', 'partner'])
            ->where('siap_participant_id', $participant->id)
            ->where('status', SiapAttempt::STATUS_COMPLETED)
            ->where('is_shared_with_participant', true)
            ->latest('completed_at')
            ->get();

        return view('siap-v2.participant.portal', compact('participant', 'assignments', 'sharedAttempts'));
    }

    public function showTest(Request $request, SiapSessionParticipant $assignment): View|RedirectResponse
    {
        /** @var SiapParticipant $participant */
        $participant = $request->attributes->get('siapParticipant')
            ?? $this->participantAuth->currentParticipant();

        abort_if((int) $assignment->siap_participant_id !== (int) $participant->id, 403);

        $assignment->loadMissing(['session.assessment.questions', 'attempt']);
        $assessment = $assignment->session->assessment;

        if ($assignment->status === SiapSessionParticipant::STATUS_NOT_STARTED) {
            $assignment->update([
                'status' => SiapSessionParticipant::STATUS_IN_PROGRESS,
                'access_ip' => $request->ip(),
            ]);
        }

        $questions = $assessment->questions()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        return view('siap-v2.participant.test', [
            'participant' => $participant,
            'assignment' => $assignment,
            'session' => $assignment->session,
            'assessment' => $assessment,
            'questions' => $questions,
        ]);
    }

    public function submitTest(Request $request, SiapSessionParticipant $assignment): RedirectResponse
    {
        /** @var SiapParticipant $participant */
        $participant = $request->attributes->get('siapParticipant')
            ?? $this->participantAuth->currentParticipant();

        abort_if((int) $assignment->siap_participant_id !== (int) $participant->id, 403);

        $assignment->loadMissing('session.assessment');
        $session = $assignment->session;
        $assessment = $session->assessment;

        if ($assignment->status === SiapSessionParticipant::STATUS_COMPLETED && $assignment->siap_attempt_id) {
            return redirect()->route('siap.participant.test', $assignment)
                ->with('siap_toast', 'Jawaban asesmen Anda telah diterima.');
        }

        $validated = $request->validate([
            'answers' => ['nullable', 'array'],
            'time_spent_seconds' => ['nullable', 'integer', 'min:0'],
        ]);

        $answers = $validated['answers'] ?? [];
        $scored = $this->assessmentService->calculateResults($assessment, $answers);

        $attempt = SiapAttempt::create([
            'user_id' => $session->partner->user_id,
            'siap_assessment_id' => $assessment->id,
            'siap_partner_id' => $session->siap_partner_id,
            'siap_participant_id' => $participant->id,
            'siap_session_id' => $session->id,
            'status' => SiapAttempt::STATUS_COMPLETED,
            'participant_name' => $participant->full_name,
            'google_email' => $participant->email,
            'birth_date' => $participant->birth_date,
            'whatsapp' => $participant->phone,
            'answers' => $answers,
            'scores' => $scored['scores'],
            'dominant_profile' => $scored['dominant_profile'],
            'is_full_unlocked' => true,
            'is_shared_with_participant' => false,
            'unlocked_at' => now(),
            'time_spent_seconds' => (int) ($validated['time_spent_seconds'] ?? 0),
            'started_at' => $assignment->created_at ?? now(),
            'completed_at' => now(),
        ]);

        $assignment->update([
            'siap_attempt_id' => $attempt->id,
            'status' => SiapSessionParticipant::STATUS_COMPLETED,
            'access_ip' => $request->ip(),
        ]);

        return redirect()->route('siap.participant.test', $assignment)
            ->with('siap_test_completed', $attempt->id);
    }

    public function showSharedReport(Request $request, SiapAttempt $attempt): View
    {
        /** @var SiapParticipant $participant */
        $participant = $request->attributes->get('siapParticipant')
            ?? $this->participantAuth->currentParticipant();

        abort_if(
            (int) $attempt->siap_participant_id !== (int) $participant->id
            || ! $attempt->is_shared_with_participant,
            403
        );

        $attempt->loadMissing(['assessment', 'partner', 'participant']);

        return view('siap-v2.participant.report', compact('participant', 'attempt'));
    }
}
