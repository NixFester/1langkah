<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiapAssessment;
use App\Models\SiapAttempt;
use App\Models\SiapPartner;
use App\Services\SiapAssessmentService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SiapRespondentController extends Controller
{
    public function __construct(private SiapAssessmentService $siapService) {}

    /**
     * Display combined list of B2C and B2B2C assessment respondents.
     */
    public function index(Request $request): View
    {
        $source = (string) $request->query('source', 'all');
        $access = (string) $request->query('access', 'all');
        $status = (string) $request->query('status', SiapAttempt::STATUS_COMPLETED);

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'assessment_id' => $request->query('assessment_id'),
            'source' => in_array($source, ['all', 'b2c', 'b2b'], true) ? $source : 'all',
            'partner_id' => $request->query('partner_id'),
            'access' => in_array($access, ['all', 'paid', 'preview'], true) ? $access : 'all',
            'status' => in_array($status, [SiapAttempt::STATUS_COMPLETED, SiapAttempt::STATUS_IN_PROGRESS, 'all'], true)
                ? $status
                : SiapAttempt::STATUS_COMPLETED,
        ];

        $attempts = SiapAttempt::with(['user', 'assessment', 'partner', 'participant', 'session'])
            ->filterAdmin($filters)
            ->orderByRaw('COALESCE(completed_at, updated_at) DESC')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $aggregate = SiapAttempt::query()
            ->selectRaw(
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed_total,
                 SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as in_progress_total,
                 SUM(CASE WHEN status = ? AND siap_partner_id IS NULL THEN 1 ELSE 0 END) as completed_b2c,
                 SUM(CASE WHEN status = ? AND siap_partner_id IS NOT NULL THEN 1 ELSE 0 END) as completed_b2b,
                 SUM(CASE WHEN status = ? AND is_full_unlocked = 1 THEN 1 ELSE 0 END) as unlocked_total,
                 SUM(CASE WHEN status = ? AND is_full_unlocked = 0 THEN 1 ELSE 0 END) as preview_total',
                [
                    SiapAttempt::STATUS_COMPLETED,
                    SiapAttempt::STATUS_IN_PROGRESS,
                    SiapAttempt::STATUS_COMPLETED,
                    SiapAttempt::STATUS_COMPLETED,
                    SiapAttempt::STATUS_COMPLETED,
                    SiapAttempt::STATUS_COMPLETED,
                ]
            )
            ->first();

        $stats = [
            'completed_total' => (int) ($aggregate->completed_total ?? 0),
            'in_progress_total' => (int) ($aggregate->in_progress_total ?? 0),
            'completed_b2c' => (int) ($aggregate->completed_b2c ?? 0),
            'completed_b2b' => (int) ($aggregate->completed_b2b ?? 0),
            'unlocked_total' => (int) ($aggregate->unlocked_total ?? 0),
            'preview_total' => (int) ($aggregate->preview_total ?? 0),
        ];

        $assessments = SiapAssessment::orderBy('sort_order')->get(['id', 'title', 'question_count']);
        $partners = SiapPartner::orderBy('organization_name')->get(['id', 'organization_name', 'code']);

        return view('siap-v2.admin.respondents', compact(
            'attempts',
            'assessments',
            'partners',
            'stats',
            'filters'
        ));
    }

    /**
     * Show unblurred admin detail view for a single assessment attempt including submitted answers.
     */
    public function show(SiapAttempt $attempt): View
    {
        $attempt->load([
            'user',
            'assessment.categories',
            'assessment.questions.category',
            'partner',
            'participant',
            'session',
            'orders',
            'certificate',
        ]);

        $assessment = $attempt->assessment;
        $answers = is_array($attempt->answers) ? $attempt->answers : [];

        $scores = is_array($attempt->scores) && $attempt->scores !== []
            ? $attempt->scores
            : (($assessment && $answers !== []) ? $this->siapService->calculateResults($assessment, $answers)['scores'] : []);

        $recommendations = ($attempt->isCompleted() && $assessment && $scores !== [])
            ? $this->siapService->buildRecommendations($assessment, $scores)
            : [];

        $categoriesBySlug = $assessment?->categories?->keyBy('slug') ?? collect();

        $likertLabels = [
            1 => 'Sangat Tidak Sesuai',
            2 => 'Tidak Sesuai',
            3 => 'Sesuai',
            4 => 'Sangat Sesuai',
        ];

        $activeQuestions = $assessment
            ? $assessment->questions->where('is_active', true)->sortBy('sort_order')->values()
            : collect();

        $answeredCount = 0;

        $answeredQuestions = $activeQuestions->map(function ($question, int $index) use (
            $assessment,
            $answers,
            $categoriesBySlug,
            $likertLabels,
            &$answeredCount
        ): array {
            $rawAnswer = $answers[$question->id] ?? $answers[(string) $question->id] ?? null;
            $hasAnswer = $rawAnswer !== null && trim((string) $rawAnswer) !== '';

            if ($hasAnswer) {
                $answeredCount++;
            }

            if ($assessment->isForcedChoice()) {
                $answerKey = $hasAnswer ? strtoupper(trim((string) $rawAnswer)) : null;
                $matchedOption = $answerKey
                    ? collect($question->options ?? [])->first(
                        fn (array $opt): bool => strtoupper((string) ($opt['key'] ?? '')) === $answerKey
                    )
                    : null;

                $categorySlug = $matchedOption['category_slug'] ?? null;
                $categoryName = $categorySlug ? $categoriesBySlug->get($categorySlug)?->name : null;

                return [
                    'number' => $index + 1,
                    'question_text' => $question->question_text,
                    'category_name' => $categoryName ?? '-',
                    'has_answer' => $hasAnswer,
                    'answer_key' => $answerKey,
                    'answer_text' => $matchedOption['text'] ?? ($hasAnswer ? (string) $rawAnswer : null),
                    'scoring_type' => 'forced_choice',
                ];
            }

            $numericValue = $hasAnswer ? (int) $rawAnswer : null;
            $likertLabel = ($numericValue !== null && array_key_exists($numericValue, $likertLabels))
                ? $likertLabels[$numericValue]
                : ($hasAnswer ? (string) $rawAnswer : null);

            return [
                'number' => $index + 1,
                'question_text' => $question->question_text,
                'category_name' => $question->category?->name ?? '-',
                'has_answer' => $hasAnswer,
                'answer_key' => $numericValue,
                'answer_text' => $likertLabel,
                'scoring_type' => 'likert',
            ];
        });

        $totalQuestions = $activeQuestions->count();

        return view('siap-v2.admin.respondent-detail', compact(
            'attempt',
            'scores',
            'recommendations',
            'answeredQuestions',
            'answeredCount',
            'totalQuestions'
        ));
    }
}
