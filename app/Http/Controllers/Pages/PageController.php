<?php

namespace App\Http\Controllers\Pages;

use App\Helpers\StringHelper;
use App\Http\Controllers\Controller;
use App\Models\Bootcamp;
use App\Models\Completion;
use App\Models\Course;
use App\Models\CourseRating;
use App\Models\Enrollment;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\MentorSession;
use App\Models\PaymentTransaction;
use App\Models\SessionProgress;
use App\Models\User;
use App\Models\UserAchievement;
use App\Models\UserActivityLog;
use App\Models\UserSetting;
use App\Models\VideoProgress;
use App\Services\CatalogService;
use App\Services\ImageService;
use App\Services\NotificationService;
use App\Services\Payment\PaymentService;
use App\Services\SiapSimulationService;
use App\Services\XpService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PageController extends Controller
{
    public function __construct(protected CatalogService $catalog) {}

    /* -----------------------------------------------------------------
     * Public / guest pages
     * ----------------------------------------------------------------- */

    public function landing(): View
    {
        return view('pages.landing', [
            'courses' => $this->catalog->recentCourses(3),
            'mentors' => $this->catalog->recentMentors(4),
            'testimonials' => $this->catalog->testimonials(),
            'bootcamp' => $this->catalog->recentBootcamp(),
        ]);
    }

    /* -----------------------------------------------------------------
     * Login / signup / logout pages
     * ----------------------------------------------------------------- */

    public function login(): View
    {
        return view('pages.login');
    }

    public function loginSubmit(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            // Redirect to intended page (e.g. quiz/SIAP) or role-specific dashboard
            $user = Auth::user();

            return redirect()->intended($user->getDashboardRoute());
        }

        return back()
            ->withErrors(['email' => 'Email atau password salah.'])
            ->onlyInput('email');
    }

    public function signup(): View
    {
        return view('pages.signup', [
            'googleData' => session('google_signup_data'),
        ]);
    }

    public function signupSubmit(Request $request): RedirectResponse
    {
        $googleData = $request->session()->get('google_signup_data');

        if ($googleData && ! empty($googleData['email'])) {
            $request->merge(['email' => $googleData['email']]);
        }

        $rules = [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['required', 'string', 'min:9', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
            'birth_place' => ['required', 'string', 'max:255'],
            'birth_date' => ['required', 'date'],
            'address' => ['required', 'string', 'max:1000'],
            'purpose' => ['required', 'string', 'max:255'],
            'password' => $googleData ? ['nullable', 'min:8'] : ['required', 'min:8'],
        ];

        $messages = [
            'phone.required' => 'Nomor HP / WhatsApp wajib diisi.',
            'phone.min' => 'Nomor HP / WhatsApp minimal 9 digit.',
            'phone.regex' => 'Format Nomor HP / WhatsApp tidak valid.',
            'birth_place.required' => 'Tempat lahir wajib diisi.',
            'birth_date.required' => 'Tanggal lahir wajib diisi.',
            'address.required' => 'Alamat lengkap wajib diisi.',
            'purpose.required' => 'Tujuan belajar wajib diisi.',
        ];

        $request->validate($rules, $messages);

        $fullName = trim($request->first_name.' '.($request->last_name ?? ''));

        $baseUsername = StringHelper::generateUsername($fullName);
        $username = StringHelper::makeUsernameUnique(
            StringHelper::sanitizeUsername($baseUsername),
            fn ($u) => User::where('username', $u)->exists()
        );

        $password = $request->filled('password')
            ? $request->password
            : StringHelper::generatePassword($username);

        $user = User::create([
            'name' => $fullName,
            'username' => $username,
            'email' => $request->email,
            'phone' => trim($request->phone),
            'birth_place' => trim($request->birth_place),
            'birth_date' => $request->birth_date,
            'address' => trim($request->address),
            'purpose' => trim($request->purpose),
            'password' => $password,
            'profile_photo' => ImageService::sanitizeExternalUrl($googleData['avatar'] ?? null),
            'role' => 'student',
        ]);

        $request->session()->forget('google_signup_data');

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function completeProfile(): View|RedirectResponse
    {
        $user = Auth::user();

        if (! $user->isStudent()) {
            return redirect()->to($user->getDashboardRoute());
        }

        $nameParts = preg_split('/\s+/', trim($user->name ?? ''), 2);

        $displayUser = clone $user;
        if (session()->has(SiapSimulationService::SESSION_KEY)) {
            $displayUser->phone = $displayUser->phone ?: '081234567890';
            $displayUser->birth_place = $displayUser->birth_place ?: 'Jakarta';
            $displayUser->birth_date = $displayUser->birth_date ?: Carbon::parse('2008-05-15');
            $displayUser->address = $displayUser->address ?: 'Jl. Simulasi Pendidikan No. 10, Jakarta Selatan';
            $displayUser->purpose = $displayUser->purpose ?: 'Eksplorasi Minat & Potensi Diri';
        }

        return view('pages.signup', [
            'isCompletingProfile' => true,
            'authUser' => $displayUser,
            'googleData' => [
                'name' => $displayUser->name,
                'first_name' => $nameParts[0] ?? $displayUser->name,
                'last_name' => $nameParts[1] ?? '',
                'email' => $displayUser->email,
                'avatar' => $displayUser->profile_photo,
            ],
        ]);
    }

    public function completeProfileSubmit(Request $request): RedirectResponse
    {
        $user = Auth::user();

        if (! $user->isStudent()) {
            return redirect()->to($user->getDashboardRoute());
        }

        $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['required', 'string', 'min:9', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
            'birth_place' => ['required', 'string', 'max:255'],
            'birth_date' => ['required', 'date'],
            'address' => ['required', 'string', 'max:1000'],
            'purpose' => ['required', 'string', 'max:255'],
        ], [
            'phone.required' => 'Nomor HP / WhatsApp wajib diisi.',
            'phone.min' => 'Nomor HP / WhatsApp minimal 9 digit.',
            'phone.regex' => 'Format Nomor HP / WhatsApp tidak valid.',
            'birth_place.required' => 'Tempat lahir wajib diisi.',
            'birth_date.required' => 'Tanggal lahir wajib diisi.',
            'address.required' => 'Alamat lengkap wajib diisi.',
            'purpose.required' => 'Tujuan belajar wajib diisi.',
        ]);

        $fullName = trim($request->first_name.' '.($request->last_name ?? ''));

        $user->update([
            'name' => $fullName,
            'phone' => trim($request->phone),
            'birth_place' => trim($request->birth_place),
            'birth_date' => $request->birth_date,
            'address' => trim($request->address),
            'purpose' => trim($request->purpose),
        ]);

        return redirect()->intended($user->getDashboardRoute())
            ->with('success', 'Data diri dan nomor HP berhasil disimpan.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $locale = session('locale');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($locale) {
            session(['locale' => $locale]);
        }

        $siapDomain = trim((string) config('app.siap_domain', ''));
        if ($siapDomain !== '' && strcasecmp($request->getHost(), $siapDomain) === 0) {
            return redirect()->route('siap.index');
        }

        return redirect()->route('landing');
    }

    /* -----------------------------------------------------------------
     * pengaturan pages (sidebar + topbar)
     * ----------------------------------------------------------------- */

    public function pengaturan(): View
    {
        $user = auth()->user();
        // Load user settings with user relation
        $user->load('settings');

        // Create settings if not exists
        if (! $user->settings) {
            UserSetting::findOrCreateForUser($user->id);
            $user->refresh();
            $user->load('settings');
        }

        return view('pages.pengaturan', [
            'authUser' => $user,
        ]);
    }

    public function updatePengaturan(Request $request): RedirectResponse
    {
        $user = auth()->user();

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email,'.$user->id],
            'phone' => $user->isStudent()
                ? ['required', 'string', 'min:9', 'max:30', 'regex:/^[0-9+\-\s()]+$/']
                : ['nullable', 'string', 'min:9', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
            'birth_place' => ['nullable', 'string', 'max:255'],
            'birth_date' => ['nullable', 'date'],
            'address' => ['nullable', 'string', 'max:1000'],
            'purpose' => ['nullable', 'string', 'max:255'],
            'bio' => ['nullable', 'string', 'max:500'],
        ];

        if ($request->filled('password')) {
            $rules['password'] = ['min:8'];
            $rules['password_confirmation'] = ['same:password'];
        }

        $request->validate($rules, [
            'phone.required' => 'Nomor HP / WhatsApp wajib diisi.',
            'phone.min' => 'Nomor HP / WhatsApp minimal 9 digit.',
            'phone.regex' => 'Format Nomor HP / WhatsApp tidak valid.',
        ]);

        $user->name = $request->name;
        $user->email = $request->email;
        if ($request->has('phone')) {
            $user->phone = $request->filled('phone') ? trim($request->phone) : null;
        }
        if ($request->has('birth_place')) {
            $user->birth_place = $request->birth_place;
        }
        if ($request->has('birth_date')) {
            $user->birth_date = $request->birth_date ?: null;
        }
        if ($request->has('address')) {
            $user->address = $request->address;
        }
        if ($request->has('purpose')) {
            $user->purpose = $request->purpose;
        }
        $user->bio = $request->bio;

        if ($request->filled('password')) {
            $user->password = $request->password; // cast hashes it
        }

        $user->save();

        return back()->with('success', __('app.msg_success_profil_berhasil_diperbarui'));
    }

    public function updateAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => 'required|image|max:20480',
        ]);

        $user = auth()->user();
        $oldPhoto = $user->profile_photo;

        try {
            $newPhoto = ImageService::uploadAndCompress($request->file('avatar'), 'users', 800, 80);
        } catch (\Throwable $e) {
            Log::error('Failed to upload user avatar.', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => __('app.msg_error_gagal_mengunggah_foto'),
            ], 500);
        }

        try {
            $user->profile_photo = $newPhoto;
            $user->save();
        } catch (\Throwable $e) {
            ImageService::deletePublicFile($newPhoto);

            throw $e;
        }

        if ($oldPhoto && $oldPhoto !== $newPhoto) {
            ImageService::deletePublicFile($oldPhoto);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'avatar_url' => asset($user->profile_photo),
            ],
        ]);
    }

    public function pesan(): View
    {
        return view('pages.pesan');
    }

    /* -----------------------------------------------------------------
     * Dashboard pages (sidebar + topbar)
     * ----------------------------------------------------------------- */

    public function dashboard(): View
    {
        $userId = auth()->id();
        $userStats = $this->catalog->userStats($userId);
        $myCourses = $userId ? $this->catalog->userEnrolledCourses($userId) : [];
        $myBootcamps = $userId ? $this->catalog->userEnrolledBootcamps($userId) : [];
        $recentActivities = $userId ? $this->catalog->recentActivities($userId) : [];
        $upcomingEvents = $this->catalog->upcomingEvents($userId);
        $recommendedCourses = $userId ? $this->catalog->recommendedCourses($userId) : [];

        // Get user's achievements
        $userAchievements = [];
        if ($userId) {
            $userAchievements = UserAchievement::where('user_id', $userId)
                ->with('achievement')
                ->orderBy('earned_at', 'desc')
                ->limit(5)
                ->get();
        }

        // Get XP data for dashboard widget
        $xpData = ['xp' => 0, 'level' => 1, 'xpToNextLevel' => 100, 'xpProgressPercent' => 0, 'leaderboard' => []];
        if ($userId) {
            $xpService = app(XpService::class);
            $user = auth()->user();
            $xpData['xp'] = $user->xp ?? 0;
            $xpData['level'] = $user->level ?? 1;
            $nextLevel = $xpService->getXpToNextLevel($userId);
            $xpData['xpToNextLevel'] = $nextLevel['xp_needed'] ?? 100;
            $xpData['xpProgressPercent'] = $nextLevel['progress_percent'] ?? 0;
            $xpData['leaderboard'] = $xpService->getLeaderboard(5);
        }

        return view('pages.dashboard', [
            'userStats' => $userStats,
            'activeCourses' => $myCourses,
            'myBootcamps' => $myBootcamps,
            'recentActivities' => $recentActivities,
            'upcomingEvents' => $upcomingEvents,
            'recommendedCourses' => $recommendedCourses,
            'userAchievements' => $userAchievements,
            'xpToNextLevel' => $xpData['xpToNextLevel'],
            'xpProgressPercent' => $xpData['xpProgressPercent'],
            'leaderboard' => $xpData['leaderboard'],
        ]);
    }

    public function kursus(): View
    {
        $userId = auth()->id();
        $myCourses = $userId ? $this->catalog->userEnrolledCourses($userId) : [];
        $userStats = $userId ? $this->catalog->userStats($userId) : [
            'courses_enrolled' => 0,
            'bootcamps_enrolled' => 0,
            'courses_completed' => 0,
            'bootcamps_completed' => 0,
            'certificates' => 0,
            'xp' => 0,
            'streak' => 0,
        ];
        $allCourses = $this->catalog->courses();

        // Courses not yet enrolled
        $enrolledIds = array_column($myCourses, 'id');
        $otherCourses = array_values(array_filter($allCourses, fn ($c) => ! in_array($c['id'], $enrolledIds)));

        return view('pages.kursus', [
            'courses' => $allCourses,
            'myCourses' => $myCourses,
            'otherCourses' => $otherCourses,
            'userStats' => $userStats,
            'categories' => $this->catalog->categories(),
            'levels' => $this->catalog->levels(),
        ]);
    }

    public function detailKursus(int $id): View
    {
        $course = $this->catalog->course($id) ?? Arr::first($this->catalog->courses());

        abort_if($course === null, 404, 'Kursus tidak ditemukan.');

        // Get gallery photos from database (pictures relationship)
        $courseModel = Course::with(['pictures', 'chapters.videos', 'chapters.resources'])->find($id);
        $photos = [];
        if ($courseModel && $courseModel->pictures) {
            $photos = $courseModel->pictures
                ->where('type', 'gallery')
                ->sortBy('order')
                ->map(fn ($pic) => ['url' => $pic->url, 'alt' => $pic->description ?? $course['title']])
                ->values()
                ->toArray();
        }

        // Get all resources for this course
        $resources = \DB::select('SELECT id, title, type, url, file_size, chapter_id FROM resources WHERE course_id = ?', [$id]);

        // Get chapters with videos
        $chapters = [];
        $completedVideoIds = [];
        $isCompleted = false;
        if ($courseModel) {
            // Get user's watched videos if logged in
            if (auth()->check()) {
                // First get all video IDs from all chapters
                $allVideoIds = [];
                foreach ($courseModel->chapters as $ch) {
                    foreach ($ch->videos as $v) {
                        $allVideoIds[] = $v->id;
                    }
                }

                // Get completed video IDs from video_progress table
                $completedVideoIds = VideoProgress::where('user_id', auth()->id())
                    ->whereIn('video_id', $allVideoIds)
                    ->where('is_completed', true)
                    ->pluck('video_id')
                    ->toArray();

                // Check if course is completed
                $isCompleted = Completion::where('user_id', auth()->id())
                    ->where('completable_type', Course::class)
                    ->where('completable_id', $id)
                    ->exists();
            }

            $chapters = $courseModel->chapters()
                ->with('videos')
                ->orderBy('order')
                ->orderBy('id')
                ->get()
                ->map(function ($ch) use ($completedVideoIds) {
                    // Get all video IDs in this chapter
                    $videoIds = $ch->videos->pluck('id')->toArray();

                    // Mark which videos are completed
                    $videos = $ch->videos->map(function ($v) use ($completedVideoIds) {
                        return [
                            'id' => $v->id,
                            'title' => $v->title,
                            'description' => $v->description,
                            'video_url' => $v->video_url,
                            'thumbnail_url' => $v->thumbnail_url,
                            'duration' => $v->duration,
                            'is_completed' => in_array($v->id, $completedVideoIds),
                        ];
                    })->toArray();

                    // Check if all videos in chapter are completed
                    $completedVideosInChapter = count(array_filter($videos, fn ($v) => $v['is_completed']));
                    $totalVideosInChapter = count($videos);
                    $allVideosCompleted = $totalVideosInChapter > 0 && $completedVideosInChapter >= $totalVideosInChapter;

                    return [
                        'id' => $ch->id,
                        'title' => $ch->title,
                        'lessons' => $ch->videos->count(),
                        'duration' => $ch->duration ?? '0h',
                        'video_url' => $ch->video_url,
                        'thumbnail_url' => $ch->thumbnail_url,
                        'description' => $ch->description,
                        'videos' => $videos,
                        'is_completed' => $allVideosCompleted,
                        'completed_videos' => $completedVideosInChapter,
                        'total_videos' => $totalVideosInChapter,
                    ];
                })
                ->toArray();
        }

        // Get reviews with pagination (server calculates average)
        $reviewsQuery = CourseRating::where('course_id', $id)
            ->with('user:id,name,profile_photo')
            ->orderBy('created_at', 'desc');

        $reviews = $reviewsQuery->paginate(5);

        // Get user's own rating if logged in
        $userRating = null;
        if (auth()->check()) {
            $userRating = CourseRating::where('user_id', auth()->id())
                ->where('course_id', $id)
                ->first();
        }

        $isEnrolled = auth()->check() && $this->isUserEnrolled(auth()->id(), 'course', $course['id']);

        // Get actual enrollment count from database
        $enrolledCount = Enrollment::where('purchasable_type', Course::class)
            ->where('purchasable_id', $id)
            ->count();

        return view('pages.detail-kursus', [
            'course' => $course,
            'chapters' => $chapters,
            'photos' => $photos,
            'resources' => $resources,
            'isEnrolled' => $isEnrolled,
            'reviews' => $reviews,
            'userRating' => $userRating,
            'enrolledCount' => $enrolledCount,
            'isCompleted' => $isCompleted,
        ]);
    }

    public function kursusSaya(): View
    {
        $userId = auth()->id();
        $myCourses = $this->catalog->userEnrolledCourses($userId);
        $userStats = $this->catalog->userStats($userId);
        $allCourses = $this->catalog->courses();

        // Courses not yet enrolled
        $enrolledIds = array_column($myCourses, 'id');
        $otherCourses = array_values(array_filter($allCourses, fn ($c) => ! in_array($c['id'], $enrolledIds)));

        // Completed courses (marked complete in DB or progress = 100)
        $completedCourses = array_values(array_filter($myCourses, fn ($c) => ($c['is_completed'] ?? false) || ($c['progress'] ?? 0) >= 100));

        return view('pages.kursus-saya', [
            'myCourses' => $myCourses,
            'completedCourses' => $completedCourses,
            'otherCourses' => $otherCourses,
            'userStats' => $userStats,
        ]);
    }

    public function bootcampsSaya(): View
    {
        $userId = auth()->id();

        return view('pages.bootcamps-saya', [
            'myBootcamps' => $this->catalog->userEnrolledBootcamps($userId),
            'userStats' => $this->catalog->userStats($userId),
        ]);
    }

    public function onlineBootcamp(): View
    {
        $bootcamps = $this->catalog->bootcamps()['online'];

        // Add enrolled count to each bootcamp
        foreach ($bootcamps as &$bootcamp) {
            $bootcamp['enrolled_count'] = Enrollment::where('purchasable_type', Bootcamp::class)
                ->where('purchasable_id', $bootcamp['id'])
                ->count();
        }

        return view('pages.online-bootcamp', [
            'bootcamps' => $bootcamps,
        ]);
    }

    public function detailOnlineBootcamp(int $id): View
    {
        $bootcamp = $this->catalog->onlineBootcamp($id) ?? Arr::first($this->catalog->bootcamps()['online'] ?? []);

        abort_if($bootcamp === null, 404, 'Bootcamp online tidak ditemukan.');
        $isEnrolled = auth()->check() && $this->isUserEnrolled(auth()->id(), 'online', $bootcamp['id']);

        // Get actual enrollment count from database
        $enrolledCount = Enrollment::where('purchasable_type', Bootcamp::class)
            ->where('purchasable_id', $bootcamp['id'])
            ->count();

        // Get sessions with attendance status
        $sessions = $this->catalog->onlineSessions($bootcamp['id']);
        if (auth()->check() && ! empty($sessions)) {
            $sessionIds = array_column($sessions, 'id');
            $attendedSessionIds = SessionProgress::where('user_id', auth()->id())
                ->whereIn('bootcamp_session_id', $sessionIds)
                ->whereNotNull('clicked_at')
                ->pluck('bootcamp_session_id')
                ->toArray();

            // Add has_attended flag to each session
            foreach ($sessions as &$session) {
                $session['has_attended'] = in_array($session['id'] ?? 0, $attendedSessionIds);
            }
        }

        return view('pages.detail-online-bootcamp', [
            'bootcamp' => $bootcamp,
            'sessions' => $sessions,
            'isEnrolled' => $isEnrolled,
            'enrolledCount' => $enrolledCount,
        ]);
    }

    public function offlineBootcamp(): View
    {
        return view('pages.offline-bootcamp', [
            'bootcamps' => $this->catalog->bootcamps()['offline'],
        ]);
    }

    public function detailOfflineBootcamp(int $id): View
    {
        $bootcamp = $this->catalog->offlineBootcamp($id) ?? Arr::first($this->catalog->bootcamps()['offline'] ?? []);

        abort_if($bootcamp === null, 404, 'Bootcamp offline tidak ditemukan.');
        $isEnrolled = auth()->check() && $this->isUserEnrolled(auth()->id(), 'offline', $bootcamp['id']);

        // Get actual enrollment count from database
        $enrolledCount = Enrollment::where('purchasable_type', Bootcamp::class)
            ->where('purchasable_id', $bootcamp['id'])
            ->count();

        return view('pages.detail-offline-bootcamp', [
            'bootcamp' => $bootcamp,
            'features' => $this->catalog->offlineFeatures(),
            'isEnrolled' => $isEnrolled,
            'enrolledCount' => $enrolledCount,
        ]);
    }

    public function mentor(): View
    {
        return view('pages.mentor', [
            'mentors' => $this->catalog->mentors(),
            'categories' => $this->catalog->mentorCategories(),
        ]);
    }

    public function profilMentor(int $id): View
    {
        $mentor = $this->catalog->mentor($id);

        if (! $mentor) {
            abort(404, __('app.msg_abort_mentor_tidak_ditemukan'));
        }

        return view('pages.profil-mentor', [
            'mentor' => $mentor,
        ]);
    }

    public function event(): View
    {
        return view('pages.event', [
            'events' => $this->catalog->events(),
        ]);
    }

    public function detailEvent(int $id): View
    {
        $event = $this->catalog->event($id);

        // Check if user is registered
        $isRegistered = false;
        if (auth()->check()) {
            $isRegistered = EventRegistration::where('user_id', auth()->id())
                ->where('event_id', $id)
                ->exists();
        }

        return view('pages.detail-event', [
            'event' => $event,
            'isRegistered' => $isRegistered,
        ]);
    }

    public function registerEvent(int $id): RedirectResponse
    {
        $event = Event::find($id);

        if (! $event) {
            return back()->with('error', __('app.msg_error_event_tidak_ditemukan'));
        }

        // Check if user is already registered
        $user = auth()->user();
        $existingReg = EventRegistration::where('user_id', $user->id)
            ->where('event_id', $event->id)
            ->first();

        if ($existingReg) {
            return redirect()->back()->with('info', __('app.msg_info_anda_sudah_terdaftar_di_event_ini'));
        }

        // Check if event is free or paid
        // For now, redirect to pembayaran page with event data in session
        if ($event->price && $event->price !== '0' && strtolower($event->price) !== 'gratis') {
            // Store event registration data in session for post-payment processing
            session([
                'pending_event_registration' => [
                    'event_id' => $event->id,
                    'event_title' => $event->title,
                    'event_date' => $event->start_date,
                    'price' => $event->price,
                    'formatted_price' => $event->formatted_price ?? $event->price,
                ],
            ]);

            return redirect()->route('pembayaran')->with('pending_event_registration', true);
        }

        // For free events, register directly
        $ticketCode = 'EVT-'.strtoupper(uniqid()).'-'.date('Ymd');

        EventRegistration::create([
            'user_id' => $user->id,
            'event_id' => $event->id,
            'status' => 'registered',
            'ticket_code' => $ticketCode,
            'registered_at' => now(),
        ]);

        // Update registered count
        $event->increment('registered_count');

        return redirect()->back()->with('success', __('app.msg_success_berhasil_mendaftar_event'));
    }

    public function kalender(Request $request): View
    {
        $year = $request->input('year', now()->year);
        $month = $request->input('month', now()->month);
        $userId = auth()->id();

        return view('pages.kalender', [
            // All events and bootcamps for client-side filtering
            'allCalendarEvents' => $this->catalog->calendarEvents($year, $month),
            // User's enrolled course IDs and bootcamp IDs for filtering
            'userEnrolledCourses' => $this->catalog->userEnrolledCourses($userId),
            'userEnrolledBootcamps' => $this->catalog->userEnrolledBootcamps($userId),
            'userRegisteredEvents' => $this->catalog->userRegisteredEvents($userId),
            'currentYear' => (int) $year,
            'currentMonth' => (int) $month,
        ]);
    }

    public function pembayaran(?int $id = null): View
    {
        $isPaymentBypassAccount = auth()->check() && auth()->user()->hasPaymentBypass();

        // Check if there's a pending mentor session from booking flow
        $pendingMentorSession = session('pending_mentor_session');

        // If there's a pending mentor session, display it
        if ($pendingMentorSession) {
            return view('pages.pembayaran', [
                'item' => [
                    'id' => $pendingMentorSession['mentor_id'],
                    'kind' => 'mentor_session',
                    'title' => 'Sesi Mentoring dengan '.$pendingMentorSession['mentor_name'],
                    'price' => $pendingMentorSession['price'],
                    'formatted_price' => $pendingMentorSession['formatted_price'],
                    'description' => 'Sesi mentoring pada '.Carbon::parse($pendingMentorSession['booked_date'])->format('d M Y').' pukul '.$pendingMentorSession['booked_time'],
                    'subtitle' => 'Mentoring 1-on-1 via Google Meet / Zoom',
                ],
                'isEnrolled' => false,
                'isPaymentBypassAccount' => $isPaymentBypassAccount,
            ]);
        }

        // Check if there's a pending event registration from booking flow
        $pendingEventRegistration = session('pending_event_registration');

        if ($pendingEventRegistration) {
            $event = Event::find($pendingEventRegistration['event_id']);
            $eventDate = $event ? Carbon::parse($event->start_date)->format('d M Y H:i').' WIB' : $pendingEventRegistration['event_date'];

            return view('pages.pembayaran', [
                'item' => [
                    'id' => $pendingEventRegistration['event_id'],
                    'kind' => 'event_registration',
                    'title' => 'Pendaftaran Event: '.$pendingEventRegistration['event_title'],
                    'price' => $pendingEventRegistration['price'],
                    'formatted_price' => $pendingEventRegistration['formatted_price'],
                    'description' => $eventDate.($event && $event->location ? ' - '.$event->location : ''),
                    'subtitle' => 'Akses event dan materi',
                ],
                'isEnrolled' => false,
                'isPaymentBypassAccount' => $isPaymentBypassAccount,
            ]);
        }

        // Pembayaran can be triggered from course, bootcamp, or mentor.
        // We resolve a "display item" from whichever catalog matches.
        $item = null;
        if ($course = $this->catalog->course((int) $id)) {
            $item = $course + ['kind' => 'course'];
        } elseif ($online = $this->catalog->onlineBootcamp((int) $id)) {
            $item = $online + ['kind' => 'online'];
        } elseif ($offline = $this->catalog->offlineBootcamp((int) $id)) {
            $item = $offline + ['kind' => 'offline'];
        } elseif ($mentor = $this->catalog->mentor((int) $id)) {
            $item = $mentor + ['kind' => 'mentor'];
        }

        if (! $item) {
            $course = Arr::first($this->catalog->courses());

            abort_if($course === null, 404, 'Item pembayaran tidak ditemukan.');

            $item = $course + ['kind' => 'course'];
        }

        // Check if already enrolled
        $isEnrolled = false;
        if (auth()->check() && isset($item['id'])) {
            $isEnrolled = $this->isUserEnrolled(auth()->id(), $item['kind'], $item['id']);
        }

        return view('pages.pembayaran', [
            'item' => $item,
            'isEnrolled' => $isEnrolled,
            'isPaymentBypassAccount' => $isPaymentBypassAccount,
        ]);
    }

    /**
     * Process payment using the configured payment driver
     * (Supports mock and xendit drivers based on PAYMENT_DRIVER config)
     */
    public function processPayment(Request $request): RedirectResponse
    {
        $user = auth()->user();
        $itemKind = $request->input('item_kind');
        $itemId = $request->input('item_id');

        // Handle mentor session booking
        if ($itemKind === 'mentor_session') {
            return $this->processMentorSessionPayment($request, $user);
        }

        // Handle event registration
        if ($itemKind === 'event_registration') {
            return $this->processEventPayment($request, $user);
        }

        // Handle course/bootcamp enrollment
        return $this->processEnrollmentPayment($request, $user);
    }

    /**
     * Process mentor session payment
     */
    private function processMentorSessionPayment(Request $request, $user): RedirectResponse
    {
        $bookingData = session('pending_mentor_session');

        if (! $bookingData) {
            return redirect()->route('dashboard')->with('error', __('app.msg_error_data_booking_tidak_ditemukan_silakan_pes'));
        }

        // Check if user already has an active session
        $existingSession = MentorSession::where('user_id', $user->id)
            ->whereIn('status', [MentorSession::STATUS_PENDING, MentorSession::STATUS_ACTIVE])
            ->first();

        if ($existingSession) {
            session()->forget('pending_mentor_session');

            return redirect()->route('my-sessions')->with('error', __('app.msg_error_anda_masih_memiliki_sesi_mentoring_yang_'));
        }

        // Get price from booking data
        $amount = (int) str_replace(['Rp ', '.', ','], '', $bookingData['price'] ?? 0);

        if ($user->hasPaymentBypass()) {
            PaymentTransaction::create([
                'user_id' => $user->id,
                'external_id' => 'SIM-BYPASS-MENTOR-'.strtoupper(Str::random(8)),
                'payment_id' => 'PAY-'.strtoupper(Str::random(10)),
                'driver' => 'qr_simulation_bypass',
                'item_type' => MentorSession::class,
                'item_id' => $bookingData['mentor_id'],
                'amount' => 0,
                'status' => 'PAID',
                'item_name' => 'Sesi Mentoring',
                'metadata' => ['bypass' => true],
                'paid_at' => now(),
            ]);

            MentorSession::create([
                'user_id' => $user->id,
                'mentor_id' => $bookingData['mentor_id'],
                'booked_date' => $bookingData['booked_date'],
                'booked_time' => $bookingData['booked_time'],
                'notes' => $bookingData['notes'] ?? null,
                'status' => MentorSession::STATUS_PENDING,
            ]);

            session()->forget('pending_mentor_session');

            return redirect()->route('my-sessions')->with('success', __('app.msg_success_sesi_mentoring_berhasil_dipesan_mentor_a'));
        }

        // Create payment via PaymentService
        $paymentService = app(PaymentService::class);
        $paymentResult = $paymentService->createPayment(
            $user,
            'mentor_session',
            $bookingData['mentor_id'],
            $amount,
            'Sesi Mentoring',
            [
                'mentor_id' => $bookingData['mentor_id'],
                'mentor_name' => $bookingData['mentor_name'],
                'booked_date' => $bookingData['booked_date'],
                'booked_time' => $bookingData['booked_time'],
                'notes' => $bookingData['notes'] ?? null,
            ]
        );

        if (! $paymentResult['success']) {
            return redirect()->route('pembayaran')->with('error', $paymentResult['error'] ?? 'Payment failed');
        }

        // For mock driver, process immediately
        if ($paymentService->isMockDriver()) {
            $session = MentorSession::create([
                'user_id' => $user->id,
                'mentor_id' => $bookingData['mentor_id'],
                'booked_date' => $bookingData['booked_date'],
                'booked_time' => $bookingData['booked_time'],
                'notes' => $bookingData['notes'] ?? null,
                'status' => MentorSession::STATUS_PENDING,
            ]);

            session()->forget('pending_mentor_session');

            return redirect()->route('my-sessions')->with('success', __('app.msg_success_sesi_mentoring_berhasil_dipesan_mentor_a'));
        }

        // For Xendit, redirect to checkout
        if ($paymentService->requiresRedirect() && ! empty($paymentResult['checkout_url'])) {
            // Store transaction ID in session for webhook processing
            session(['pending_payment_transaction' => [
                'external_id' => $paymentResult['external_id'],
                'payment_id' => $paymentResult['payment_id'] ?? null,
                'driver' => 'xendit',
                'item_type' => 'mentor_session',
            ]]);

            return redirect($paymentResult['checkout_url']);
        }

        return redirect()->route('pembayaran')->with('error', 'Unable to process payment');
    }

    /**
     * Process event registration payment
     */
    private function processEventPayment(Request $request, $user): RedirectResponse
    {
        $registrationData = session('pending_event_registration');

        if (! $registrationData) {
            return redirect()->route('dashboard')->with('error', __('app.msg_error_data_pendaftaran_tidak_ditemukan_silakan'));
        }

        $event = Event::find($registrationData['event_id']);
        if (! $event) {
            return redirect()->route('dashboard')->with('error', __('app.msg_error_event_tidak_ditemukan'));
        }

        // Check if already registered
        $existingReg = EventRegistration::where('user_id', $user->id)
            ->where('event_id', $event->id)
            ->first();

        if ($existingReg) {
            session()->forget('pending_event_registration');

            return redirect()->route('detail-event', $event->id)->with('info', __('app.msg_info_anda_sudah_terdaftar_di_event_ini'));
        }

        // Get price
        $amount = (int) str_replace(['Rp ', '.', ','], '', $registrationData['price'] ?? 0);

        if ($user->hasPaymentBypass()) {
            PaymentTransaction::create([
                'user_id' => $user->id,
                'external_id' => 'SIM-BYPASS-EVENT-'.strtoupper(Str::random(8)),
                'payment_id' => 'PAY-'.strtoupper(Str::random(10)),
                'driver' => 'qr_simulation_bypass',
                'item_type' => Event::class,
                'item_id' => $event->id,
                'amount' => 0,
                'status' => 'PAID',
                'item_name' => 'Pendaftaran Event: '.$event->title,
                'metadata' => ['bypass' => true],
                'paid_at' => now(),
            ]);

            $ticketCode = 'EVT-'.strtoupper(uniqid()).'-'.date('Ymd');
            EventRegistration::create([
                'user_id' => $user->id,
                'event_id' => $event->id,
                'status' => 'registered',
                'ticket_code' => $ticketCode,
                'registered_at' => now(),
            ]);

            $event->increment('registered_count');
            session()->forget('pending_event_registration');

            return redirect()->route('detail-event', $event->id)->with('success', __('app.msg_success_berhasil_terdaftar_di_event'));
        }

        // Create payment via PaymentService
        $paymentService = app(PaymentService::class);
        $paymentResult = $paymentService->createPayment(
            $user,
            'event',
            $event->id,
            $amount,
            'Pendaftaran Event: '.$event->title,
            [
                'event_id' => $event->id,
                'event_title' => $event->title,
            ]
        );

        if (! $paymentResult['success']) {
            return redirect()->route('pembayaran')->with('error', $paymentResult['error'] ?? 'Payment failed');
        }

        // For mock driver, process immediately
        if ($paymentService->isMockDriver()) {
            $ticketCode = 'EVT-'.strtoupper(uniqid()).'-'.date('Ymd');
            EventRegistration::create([
                'user_id' => $user->id,
                'event_id' => $event->id,
                'status' => 'registered',
                'ticket_code' => $ticketCode,
                'registered_at' => now(),
            ]);

            $event->increment('registered_count');
            session()->forget('pending_event_registration');

            return redirect()->route('detail-event', $event->id)->with('success', __('app.msg_success_berhasil_terdaftar_di_event'));
        }

        // For Xendit, redirect to checkout
        if ($paymentService->requiresRedirect() && ! empty($paymentResult['checkout_url'])) {
            session(['pending_payment_transaction' => [
                'external_id' => $paymentResult['external_id'],
                'payment_id' => $paymentResult['payment_id'] ?? null,
                'driver' => 'xendit',
                'item_type' => 'event',
            ]]);

            return redirect($paymentResult['checkout_url']);
        }

        return redirect()->route('pembayaran')->with('error', 'Unable to process payment');
    }

    /**
     * Process course/bootcamp enrollment payment
     */
    private function processEnrollmentPayment(Request $request, $user): RedirectResponse
    {
        $request->validate([
            'item_id' => ['required', 'integer'],
            'item_kind' => ['required', 'string', 'in:course,online,offline'],
        ]);

        $itemKind = $request->input('item_kind');
        $itemId = $request->input('item_id');

        // Determine the purchasable type
        $purchasableType = match ($itemKind) {
            'course' => Course::class,
            'online', 'offline' => Bootcamp::class,
            default => null,
        };

        if (! $purchasableType) {
            return redirect()->back()->with('error', __('app.msg_error_jenis_item_tidak_valid'));
        }

        // Check if already enrolled
        if ($this->isUserEnrolled($user->id, $itemKind, $itemId)) {
            return redirect()->to($this->getEnrollmentRedirectUrl($itemKind, $itemId))
                ->with('info', __('app.msg_info_kamu_sudah_terdaftar_di_item_ini'));
        }

        // Get item details
        $item = $this->getItemDetails($itemKind, $itemId);
        if (! $item) {
            return redirect()->back()->with('error', __('app.msg_error_item_tidak_ditemukan'));
        }

        // Get amount
        $amount = (int) ($item['price_raw'] ?? $item['price'] ?? 0);

        if ($user->hasPaymentBypass()) {
            PaymentTransaction::create([
                'user_id' => $user->id,
                'external_id' => 'SIM-BYPASS-ENROLL-'.strtoupper(Str::random(8)),
                'payment_id' => 'PAY-'.strtoupper(Str::random(10)),
                'driver' => 'qr_simulation_bypass',
                'item_type' => $purchasableType,
                'item_id' => $itemId,
                'amount' => 0,
                'status' => 'PAID',
                'item_name' => $item['title'],
                'metadata' => ['bypass' => true, 'item_type' => $itemKind],
                'paid_at' => now(),
            ]);

            Enrollment::create([
                'user_id' => $user->id,
                'purchasable_type' => $purchasableType,
                'purchasable_id' => $itemId,
                'status' => 'active',
            ]);

            UserActivityLog::create([
                'user_id' => $user->id,
                'action' => 'enrolled',
                'loggable_type' => $purchasableType,
                'loggable_id' => $itemId,
            ]);

            app(NotificationService::class)->enrolled($user->id, $item['title'], $itemKind, $itemId);

            return redirect()->to($this->getEnrollmentRedirectUrl($itemKind, $itemId))
                ->with('success', __('app.msg_registered_item', ['item' => $item['title']]));
        }

        // Create payment via PaymentService
        $paymentService = app(PaymentService::class);
        $paymentResult = $paymentService->createPayment(
            $user,
            $itemKind,
            $itemId,
            $amount,
            $item['title'],
            [
                'item_type' => $itemKind,
                'item_id' => $itemId,
                'item_title' => $item['title'],
            ]
        );

        if (! $paymentResult['success']) {
            return redirect()->route('pembayaran', ['id' => $itemId])->with('error', $paymentResult['error'] ?? 'Payment failed');
        }

        // For mock driver, process enrollment immediately
        if ($paymentService->isMockDriver()) {
            Enrollment::create([
                'user_id' => $user->id,
                'purchasable_type' => $purchasableType,
                'purchasable_id' => $itemId,
                'status' => 'active',
            ]);

            UserActivityLog::create([
                'user_id' => $user->id,
                'action' => 'enrolled',
                'loggable_type' => $purchasableType,
                'loggable_id' => $itemId,
            ]);

            app(NotificationService::class)->enrolled($user->id, $item['title'], $itemKind, $itemId);

            return redirect()->to($this->getEnrollmentRedirectUrl($itemKind, $itemId))
                ->with('success', __('app.msg_registered_item', ['item' => $item['title']]));
        }

        // For Xendit, redirect to checkout
        if ($paymentService->requiresRedirect() && ! empty($paymentResult['checkout_url'])) {
            session(['pending_payment_transaction' => [
                'external_id' => $paymentResult['external_id'],
                'payment_id' => $paymentResult['payment_id'] ?? null,
                'driver' => 'xendit',
                'item_type' => $itemKind,
                'item_id' => $itemId,
            ]]);

            return redirect($paymentResult['checkout_url']);
        }

        return redirect()->route('pembayaran', ['id' => $itemId])->with('error', 'Unable to process payment');
    }

    /**
     * Get item details for payment
     */
    private function getItemDetails(string $itemKind, int $itemId): ?array
    {
        return match ($itemKind) {
            'course' => $this->catalog->course($itemId),
            'online' => $this->catalog->onlineBootcamp($itemId),
            'offline' => $this->catalog->offlineBootcamp($itemId),
            default => null,
        };
    }

    /**
     * Check if user is already enrolled in an item
     */
    private function isUserEnrolled(int $userId, string $kind, int $itemId): bool
    {
        $purchasableType = match ($kind) {
            'course' => Course::class,
            'online', 'offline' => Bootcamp::class,
            default => null,
        };

        if (! $purchasableType) {
            return false;
        }

        return Enrollment::where('user_id', $userId)
            ->where('purchasable_type', $purchasableType)
            ->where('purchasable_id', $itemId)
            ->exists();
    }

    /**
     * Get the redirect URL after successful enrollment
     */
    private function getEnrollmentRedirectUrl(string $kind, int $itemId): string
    {
        return match ($kind) {
            'course' => route('detail-kursus', ['id' => $itemId]),
            'online' => route('detail-online-bootcamp', ['id' => $itemId]),
            'offline' => route('detail-offline-bootcamp', ['id' => $itemId]),
            default => route('dashboard'),
        };
    }

    /**
     * Get item name for success message
     */
    private function getItemName(string $kind, int $itemId): string
    {
        return match ($kind) {
            'course' => ($course = Course::find($itemId)) ? $course->title : 'kursus',
            'online' => ($bootcamp = Bootcamp::find($itemId)) ? $bootcamp->title : 'bootcamp',
            'offline' => ($bootcamp = Bootcamp::find($itemId)) ? $bootcamp->title : 'bootcamp',
            default => 'item',
        };
    }
}
