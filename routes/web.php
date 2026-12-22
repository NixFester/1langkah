<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\GlobalQuizController;
use App\Http\Controllers\Admin\OptionController;
use App\Http\Controllers\Admin\PictureController;
use App\Http\Controllers\Admin\SiapAdminController;
use App\Http\Controllers\Admin\SiapBulkBatchController;
use App\Http\Controllers\Admin\SiapPusatController;
use App\Http\Controllers\Admin\SiapRespondentController;
use App\Http\Controllers\Admin\SiapSimulationAccountController;
use App\Http\Controllers\Admin\SiapSimulationController;
use App\Http\Controllers\Api\LeaderboardController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ProgressController;
use App\Http\Controllers\Api\RatingController;
use App\Http\Controllers\Api\XenditWebhookController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\LegacySiapRedirectController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Mentor\MentorAttendanceController;
use App\Http\Controllers\Mentor\MentorBootcampController;
use App\Http\Controllers\Mentor\MentorCourseController;
use App\Http\Controllers\Mentor\MentorEventController;
use App\Http\Controllers\Mentor\MentorProfileController;
use App\Http\Controllers\Mentor\MentorQuizController;
use App\Http\Controllers\Mentor\MentorSessionController as MentorSessionCtrl;
use App\Http\Controllers\MentorSessionController;
use App\Http\Controllers\Pages\AchievementController;
use App\Http\Controllers\Pages\ForumController;
use App\Http\Controllers\Pages\PageController;
use App\Http\Controllers\Pages\PortfolioController;
use App\Http\Controllers\Pages\QrController;
use App\Http\Controllers\QuizController;
use App\Http\Controllers\Siap\SiapParticipantPortalController;
use App\Http\Controllers\Siap\SiapPartnerController;
use App\Http\Controllers\Siap\SiapPortalAuthController;
use App\Http\Controllers\Student\SiapController;
use App\Http\Controllers\Student\SiapQrLoginController;
use App\Http\Controllers\Superadmin\DashboardController;
use Illuminate\Support\Facades\Route;

// ── Domain-agnostic shared routes (work same-origin on both 1langkah.com and siap.1langkah.com) ──
Route::get('lang/{locale}', LocaleController::class)->name('lang.switch');

Route::middleware('auth')->group(function () {
    Route::get('/api/notifications', [NotificationController::class, 'index'])->name('api.notifications');
    Route::get('/api/notifications/count', [NotificationController::class, 'count'])->name('api.notifications.count');
    Route::post('/api/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('api.notifications.read');
    Route::post('/api/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('api.notifications.read-all');

    Route::post('/logout', [PageController::class, 'logout'])->name('logout');
});

// ── SIAP Public Routes ───────────────────────────────────────────────────────
$registerSiapPublicRoutes = function (): void {
    Route::get('/', [SiapController::class, 'index'])->name('index');
    Route::get('/super-finger', [SiapController::class, 'superFinger'])->name('super-finger');
    Route::get('/super-finger/local-demo', [SiapController::class, 'superFingerLocalDemo'])->name('super-finger.local-demo');
    Route::get('/super-finger/scan/{order?}', [SiapController::class, 'superFingerScan'])->name('super-finger.scan');
    Route::post('/super-finger/scan/{order}/save', [SiapController::class, 'saveSuperFingerScan'])->name('super-finger.save');
    Route::get('/hasil/{attempt}/pdf', [SiapController::class, 'exportAttemptPdf'])->name('results.pdf');
    Route::get('/hasil/{attempt?}', [SiapController::class, 'results'])->name('results');
    Route::post('/pakai-kode', [SiapController::class, 'redeemBulkCode'])
        ->middleware('throttle:30,1')
        ->name('bulk.redeem');
    Route::get('/sertifikat', [SiapController::class, 'certificates'])->name('certificates');
    Route::get('/sertifikat/{certificate}/cetak', [SiapController::class, 'printCertificate'])->name('certificates.print');
    Route::get('/asesmen/{assessment}', [SiapController::class, 'intro'])->name('intro');
    Route::get('/asesmen/{assessment}/tes', [SiapController::class, 'take'])->name('take');
    Route::post('/asesmen/{assessment}/save', [SiapController::class, 'saveProgress'])->name('save');
    Route::post('/asesmen/{assessment}/submit', [SiapController::class, 'submit'])->name('submit');
    Route::get('/checkout/{product}', [SiapController::class, 'checkout'])->name('checkout');
    Route::post('/checkout/{product}/apply-promo', [SiapController::class, 'applyPromo'])->name('checkout.promo');
    Route::post('/checkout/{product}/process', [SiapController::class, 'processCheckout'])->name('checkout.process');
    Route::get('/order/{order}/success', [SiapController::class, 'orderSuccess'])->name('order.success');
    Route::post('/simulation/exit', [SiapSimulationController::class, 'exit'])->name('simulation.exit');
    Route::get('/qr-login/{token}', SiapQrLoginController::class)
        ->middleware('throttle:30,1')
        ->name('qr-login');

    // ── SIAP v2.1 B2B2C Unified Portal, Partner & Participant Routes ──────────
    Route::get('/login', [SiapPortalAuthController::class, 'redirectToLogin'])->name('portal.login.alias');
    Route::get('/masuk', [SiapPortalAuthController::class, 'showLogin'])->name('portal.login');
    Route::post('/masuk/login', [SiapPortalAuthController::class, 'loginAccount'])
        ->middleware('throttle:20,1')
        ->name('portal.login.submit');
    Route::post('/masuk/peserta', [SiapPortalAuthController::class, 'loginParticipant'])
        ->middleware('throttle:30,1')
        ->name('portal.participant.login');
    Route::post('/masuk/logout', [SiapPortalAuthController::class, 'logout'])->name('portal.logout');

    Route::prefix('mitra')
        ->name('partner.')
        ->middleware(['auth', 'siap.partner'])
        ->group(function (): void {
            Route::get('/dashboard', [SiapPartnerController::class, 'dashboard'])->name('dashboard');
            Route::get('/jaringan', [SiapPartnerController::class, 'network'])->name('network');
            Route::post('/jaringan', [SiapPartnerController::class, 'storeChildPartner'])->name('network.store');
            Route::post('/jaringan/transfer', [SiapPartnerController::class, 'transferTokens'])->name('network.transfer');

            Route::get('/peserta', [SiapPartnerController::class, 'participants'])->name('participants');
            Route::post('/peserta', [SiapPartnerController::class, 'storeParticipant'])->name('participants.store');
            Route::post('/peserta/{participant}/kirim-ulang', [SiapPartnerController::class, 'resendActivationCode'])->name('participants.resend');

            Route::get('/katalog', [SiapPartnerController::class, 'catalog'])->name('catalog');
            Route::get('/katalog/{assessment}', [SiapPartnerController::class, 'catalogDetail'])->name('catalog.detail');

            Route::get('/sesi', [SiapPartnerController::class, 'sessions'])->name('sessions');
            Route::get('/sesi/buat', [SiapPartnerController::class, 'createSession'])->name('sessions.create');
            Route::post('/sesi', [SiapPartnerController::class, 'storeSession'])->name('sessions.store');
            Route::get('/sesi/{session}', [SiapPartnerController::class, 'sessionDetail'])->name('sessions.show');

            Route::get('/laporan', [SiapPartnerController::class, 'reports'])->name('reports');
            Route::get('/laporan/{attempt}', [SiapPartnerController::class, 'reportDetail'])->name('reports.show');
            Route::post('/laporan/{attempt}/bagikan', [SiapPartnerController::class, 'toggleShareReport'])->name('reports.share');

            Route::get('/dompet', [SiapPartnerController::class, 'wallet'])->name('wallet');
            Route::post('/dompet/beli-token', [SiapPartnerController::class, 'purchaseTokens'])->name('wallet.buy-tokens');
            Route::post('/dompet/beli-paket', [SiapPartnerController::class, 'purchasePackage'])->name('wallet.buy-package');

            Route::get('/pengaturan', [SiapPartnerController::class, 'settings'])->name('settings');
            Route::post('/pengaturan', [SiapPartnerController::class, 'updateSettings'])->name('settings.update');
        });

    Route::prefix('peserta')
        ->name('participant.')
        ->middleware(['siap.participant'])
        ->group(function (): void {
            Route::get('/', [SiapParticipantPortalController::class, 'portal'])->name('portal');
            Route::get('/tes/{assignment}', [SiapParticipantPortalController::class, 'showTest'])->name('test');
            Route::post('/tes/{assignment}/kirim', [SiapParticipantPortalController::class, 'submitTest'])->name('test.submit');
            Route::get('/hasil/{attempt}', [SiapParticipantPortalController::class, 'showSharedReport'])->name('report');
        });
};

// ── SIAP Admin Routes ────────────────────────────────────────────────────────
$registerSiapAdminRoutes = function (): void {
    Route::get('/', [SiapAdminController::class, 'index'])->name('index');
    Route::get('/simulate', [SiapSimulationController::class, 'entry'])->name('simulate');
    Route::post('/simulate/start', [SiapSimulationController::class, 'start'])->name('simulate.start');
    Route::get('/simulate-super-finger', [SiapSimulationController::class, 'superFingerEntry'])->name('simulate-super-finger');
    Route::post('/simulate-super-finger/start', [SiapSimulationController::class, 'startSuperFinger'])->name('simulate-super-finger.start');
    Route::get('/simulation-accounts', [SiapSimulationAccountController::class, 'index'])->name('simulation-accounts.index');
    Route::post('/simulation-accounts', [SiapSimulationAccountController::class, 'store'])->name('simulation-accounts.store');
    Route::delete('/simulation-accounts/{simulationAccount}', [SiapSimulationAccountController::class, 'destroy'])->name('simulation-accounts.destroy');
    Route::post('/config', [SiapAdminController::class, 'updateConfig'])->name('config.update');
    Route::post('/pricing', [SiapAdminController::class, 'updatePricing'])->name('pricing.update');
    Route::get('/assessments/{assessment}/questions', [SiapAdminController::class, 'questions'])->name('questions');
    Route::post('/assessments/{assessment}/questions', [SiapAdminController::class, 'storeQuestion'])->name('questions.store');
    Route::put('/assessments/{assessment}/questions/{question}', [SiapAdminController::class, 'updateQuestion'])->name('questions.update');
    Route::delete('/assessments/{assessment}/questions/{question}', [SiapAdminController::class, 'deleteQuestion'])->name('questions.delete');
    Route::post('/redeem', [SiapAdminController::class, 'redeemCode'])->name('redeem');
    Route::patch('/orders/{order}/verify', [SiapAdminController::class, 'verifyOrder'])->name('orders.verify');
    Route::patch('/orders/{order}/fulfillment', [SiapAdminController::class, 'updateFulfillment'])->name('orders.fulfillment');
    Route::post('/promos', [SiapAdminController::class, 'storePromo'])->name('promos.store');
    Route::post('/promos/{promo}/toggle', [SiapAdminController::class, 'togglePromo'])->name('promos.toggle');
    Route::delete('/promos/{promo}', [SiapAdminController::class, 'destroyPromo'])->name('promos.destroy');

    // Batch bulk sekolah SIAP — khusus Admin SIAP
    Route::middleware('admin:admin')->group(function (): void {
        Route::get('/bulk', [SiapBulkBatchController::class, 'index'])->name('bulk.index');
        Route::post('/bulk', [SiapBulkBatchController::class, 'store'])->name('bulk.store');
        Route::get('/bulk/{batch}', [SiapBulkBatchController::class, 'show'])->name('bulk.show');
        Route::patch('/bulk/{batch}', [SiapBulkBatchController::class, 'update'])->name('bulk.update');
        Route::post('/bulk/{batch}/confirm-paid', [SiapBulkBatchController::class, 'confirmPaid'])->name('bulk.confirm-paid');
        Route::get('/bulk/{batch}/csv', [SiapBulkBatchController::class, 'downloadCsv'])->name('bulk.csv');
        Route::delete('/bulk/{batch}', [SiapBulkBatchController::class, 'destroy'])->name('bulk.destroy');
    });

    // Kode Voucher SIAP (tipe harga final, per produk) — khusus Admin SIAP
    Route::middleware('admin:admin')->group(function (): void {
        Route::get('/vouchers', [SiapAdminController::class, 'vouchers'])->name('vouchers.index');
        Route::post('/vouchers', [SiapAdminController::class, 'storeVoucher'])->name('vouchers.store');
        Route::post('/vouchers/{promo}/toggle', [SiapAdminController::class, 'toggleVoucher'])->name('vouchers.toggle');
        Route::delete('/vouchers/{promo}', [SiapAdminController::class, 'destroyVoucher'])->name('vouchers.destroy');
    });
    Route::get('/results/export-csv', [SiapAdminController::class, 'exportCsv'])->name('results.export-csv');
    Route::get('/results/export-pdf', [SiapAdminController::class, 'exportPdf'])->name('results.export-pdf');

    Route::get('/peserta-asesmen', [SiapRespondentController::class, 'index'])->name('respondents.index');
    Route::get('/peserta-asesmen/{attempt}', [SiapRespondentController::class, 'show'])
        ->whereNumber('attempt')
        ->name('respondents.show');

    // ── SIAP v2.1 Pusat (Super Admin B2B2C Tree & Package Console) ────────────
    Route::prefix('pusat')->name('pusat.')->group(function (): void {
        Route::get('/', [SiapPusatController::class, 'dashboard'])->name('dashboard');
        Route::get('/jaringan', [SiapPusatController::class, 'network'])->name('network');
        Route::post('/jaringan', [SiapPusatController::class, 'storePartner'])->name('network.store');
        Route::post('/jaringan/{partner}/status', [SiapPusatController::class, 'togglePartnerStatus'])->name('network.toggle-status');
        Route::post('/jaringan/mou-grant', [SiapPusatController::class, 'grantMou'])->name('network.mou-grant');

        Route::get('/paket', [SiapPusatController::class, 'packages'])->name('packages');
        Route::post('/paket', [SiapPusatController::class, 'storePackage'])->name('packages.store');
        Route::post('/paket/{package}/toggle', [SiapPusatController::class, 'togglePackage'])->name('packages.toggle');

        Route::get('/katalog', [SiapPusatController::class, 'catalog'])->name('catalog');
        Route::post('/katalog', [SiapPusatController::class, 'storeAssessment'])->name('catalog.store');
        Route::post('/katalog/{assessment}', [SiapPusatController::class, 'updateAssessmentMeta'])->name('catalog.update');

        Route::get('/transaksi', [SiapPusatController::class, 'transactions'])->name('transactions');
    });
};

// ── Main 1Langkah Routes ─────────────────────────────────────────────────────
$registerMainRoutes = function (): void {
    // ── Guest-only (redirect to dashboard if already logged in) ──────────────
    Route::middleware('guest')->group(function () {
        Route::get('/login', [PageController::class, 'login'])->name('login');
        Route::post('/login', [PageController::class, 'loginSubmit'])->name('login.submit');
        Route::get('/signup', [PageController::class, 'signup'])->name('signup');
        Route::get('/register', [PageController::class, 'signup'])->name('register');
        Route::post('/signup', [PageController::class, 'signupSubmit'])->name('signup.submit');

        // Google OAuth Routes
        Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google');
        Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');
        Route::get('/auth/google/cancel', [GoogleAuthController::class, 'cancelGoogleSignup'])->name('auth.google.cancel');
    });

    // ── Publicly browsable (no auth required) ────────────────────────────────
    Route::get('/', [PageController::class, 'landing'])->name('landing');
    Route::view('/about', 'pages.about')->name('about');
    Route::view('/privacy-policy', 'pages.privacy-policy')->name('privacy-policy');
    Route::view('/privacy', 'pages.privacy-policy');
    Route::view('/terms', 'pages.terms')->name('terms');

    Route::get('/kursus', [PageController::class, 'kursus'])->name('kursus');
    Route::get('/kursus/{id}', [PageController::class, 'detailKursus'])->name('detail-kursus');

    Route::get('/bootcamp/online', [PageController::class, 'onlineBootcamp'])->name('online-bootcamp');
    Route::get('/bootcamp/online/{id}', [PageController::class, 'detailOnlineBootcamp'])->name('detail-online-bootcamp');
    Route::get('/bootcamp/offline', [PageController::class, 'offlineBootcamp'])->name('offline-bootcamp');
    Route::get('/bootcamp/offline/{id}', [PageController::class, 'detailOfflineBootcamp'])->name('detail-offline-bootcamp');

    Route::get('/mentor', [PageController::class, 'mentor'])->name('mentor');
    Route::get('/mentor/{id}', [PageController::class, 'profilMentor'])->name('profil-mentor')
        ->whereNumber('id');

    Route::get('/event', [PageController::class, 'event'])->name('event');
    Route::get('/event/{id}', [PageController::class, 'detailEvent'])->name('detail-event');
    Route::post('/event/{id}/register', [PageController::class, 'registerEvent'])->name('event.register')->middleware('auth');

    // Quiz start redirects guests cleanly to /signup and returns them after registration
    Route::get('/quiz/start/{quiz}', [QuizController::class, 'start'])->name('quiz.start');

    // ── Auth-protected ────────────────────────────────────────────────────────
    Route::middleware('auth')->group(function () {
        Route::get('/lengkapi-data-diri', [PageController::class, 'completeProfile'])->name('complete-profile');
        Route::post('/lengkapi-data-diri', [PageController::class, 'completeProfileSubmit'])->name('complete-profile.submit');

        Route::get('/dashboard', [PageController::class, 'dashboard'])->name('dashboard');
        Route::get('/kursus-saya', [PageController::class, 'kursusSaya'])->name('kursus-saya');
        Route::get('/bootcamp-saya', [PageController::class, 'bootcampsSaya'])->name('bootcamps-saya');
        Route::get('/kalender', [PageController::class, 'kalender'])->name('kalender');
        Route::get('/pembayaran/{id?}', [PageController::class, 'pembayaran'])->name('pembayaran');
        Route::post('/pembayaran/proses', [PageController::class, 'processPayment'])->name('pembayaran.proses');
        Route::get('/pengaturan', [PageController::class, 'pengaturan'])->name('pengaturan');
        Route::post('/pengaturan', [PageController::class, 'updatePengaturan'])->name('pengaturan.update');
        Route::post('/api/settings/avatar', [PageController::class, 'updateAvatar'])->name('api.settings.avatar');

        // Rating submission (web route with session auth)
        Route::post('/ratings/course', [RatingController::class, 'rateCourse'])->name('ratings.course');
        Route::post('/ratings/bootcamp', [RatingController::class, 'rateBootcamp'])->name('ratings.bootcamp');

        // Session progress tracking (for online bootcamp meeting links)
        Route::post('/api/session-progress', [ProgressController::class, 'trackSession'])->name('api.session-progress');

        // Chapter/video progress tracking (for course curriculum)
        Route::post('/api/progress/chapter/{chapterId}', [ProgressController::class, 'markChapterWatched'])->name('api.progress.chapter');

        // Portfolio
        Route::get('/portofolio', [PortfolioController::class, 'index'])->name('portofolio');
        Route::post('/portofolio/share', [PortfolioController::class, 'share'])->name('portofolio.share');

        // Forum / Komunitas
        Route::get('/komunitas', [ForumController::class, 'index'])->name('komunitas');
        Route::get('/komunitas/create', [ForumController::class, 'create'])->name('komunitas.create');
        Route::post('/komunitas', [ForumController::class, 'store'])->name('komunitas.store');
        Route::get('/komunitas/{id}', [ForumController::class, 'show'])->name('komunitas.show');
        Route::post('/komunitas/reply', [ForumController::class, 'reply'])->name('komunitas.reply');
        Route::post('/komunitas/vote', [ForumController::class, 'vote'])->name('komunitas.vote');

        // QR Scan for offline bootcamp attendance
        Route::get('/scan-qr/{bootcampId?}', [QrController::class, 'scan'])->name('scan-qr');
        Route::post('/scan-qr/process', [QrController::class, 'processScan'])->name('scan-qr.process');

        // Quiz for users
        Route::get('/quiz', [QuizController::class, 'index'])->name('quiz.index');
        Route::get('/quiz/history', [QuizController::class, 'history'])->name('quiz.history');
        Route::get('/quiz/checkout/{quiz}', [QuizController::class, 'checkout'])->name('quiz.checkout');
        Route::post('/quiz/checkout/{quiz}/apply-promo', [QuizController::class, 'applyPromo'])->name('quiz.checkout.promo');
        Route::post('/quiz/checkout/{quiz}/process', [QuizController::class, 'processCheckout'])->name('quiz.checkout.process');
        Route::post('/quiz/prepay/{quiz}', [QuizController::class, 'prePay'])->name('quiz.prepay');
        Route::post('/quiz/submit/{quiz}', [QuizController::class, 'submit'])->name('quiz.submit');
        Route::get('/quiz/result/{attempt}', [QuizController::class, 'result'])->name('quiz.result');
        Route::post('/quiz/result/{attempt}/pay', [QuizController::class, 'payResult'])->name('quiz.result.pay');
        Route::get('/quiz/api/questions/{quiz}', [QuizController::class, 'apiQuestions'])->name('quiz.api.questions');

        // Achievements
        Route::get('/achievement', [AchievementController::class, 'index'])->name('achievement');

        // XP & Leaderboard API
        Route::get('/api/leaderboard', [LeaderboardController::class, 'index'])->name('api.leaderboard');
        Route::get('/api/xp/details', [LeaderboardController::class, 'details'])->name('api.xp.details');

        // Mentor Sessions (Booking)
        Route::get('/my-sessions', [MentorSessionController::class, 'mySessions'])->name('my-sessions');
        Route::post('/mentor/{userId}/book', [MentorSessionController::class, 'book'])->name('mentor.book');
        Route::patch('/my-sessions/{session}/cancel', [MentorSessionController::class, 'cancel'])->name('session.cancel');
    });

    // ── Public portfolio (shareable link) ────────────────────────────────────
    Route::get('/portfolio/{userId}', [PortfolioController::class, 'public'])->name('portfolio.public');

    // ── Payment Webhooks (no auth - called by external services) ──────────────
    Route::post('/webhook/xendit', [XenditWebhookController::class, 'handle'])->name('webhook.xendit');

    // ── QR Display page (for admin to show QR to students) ───────────────────
    Route::get('/qr/{code}', [QrController::class, 'display'])->name('scan.qr');

    // ── QR Auto-Login for Simulation Accounts (Main 1Langkah Portal) ───────
    Route::get('/qr-login/{token}', SiapQrLoginController::class)
        ->middleware('throttle:30,1')
        ->name('qr-login');

    // -- Admin-only (auth + admin middleware)
    Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');

        // QR Simulation Accounts (Platform-wide Payment Bypass)
        Route::get('/simulation-accounts', [SiapSimulationAccountController::class, 'index'])->name('simulation-accounts.index');
        Route::post('/simulation-accounts', [SiapSimulationAccountController::class, 'store'])->name('simulation-accounts.store');
        Route::delete('/simulation-accounts/{simulationAccount}', [SiapSimulationAccountController::class, 'destroy'])->name('simulation-accounts.destroy');

        Route::get('/users', [AdminController::class, 'users'])->name('users');
        Route::get('/users/new', [AdminController::class, 'createUserForm'])->name('users.new');
        Route::post('/users', [AdminController::class, 'storeUser'])->name('users.store');
        Route::get('/users/{user}/manage', [AdminController::class, 'manageUser'])->name('users.manage');
        Route::patch('/users/{user}', [AdminController::class, 'updateUser'])->name('users.update');
        Route::delete('/users/{user}', [AdminController::class, 'destroyUser'])->name('users.destroy');
        Route::patch('/users/{user}/role', [AdminController::class, 'updateUserRole'])->name('users.role');

        Route::get('/courses', [AdminController::class, 'courses'])->name('courses');
        Route::get('/courses/new', [AdminController::class, 'createCourseForm'])->name('courses.new');
        Route::post('/courses', [AdminController::class, 'storeCourse'])->name('courses.store');
        Route::get('/courses/{course}/manage', [AdminController::class, 'manageCourse'])->name('courses.manage');
        Route::patch('/courses/{course}', [AdminController::class, 'updateCourse'])->name('courses.update');
        Route::delete('/courses/{course}', [AdminController::class, 'destroyCourse'])->name('courses.destroy');

        // Chapter management
        Route::post('/courses/{course}/chapters', [AdminController::class, 'storeChapter'])->name('courses.chapters.store');
        Route::patch('/courses/{course}/chapters/{chapter}', [AdminController::class, 'updateChapter'])->name('courses.chapters.update');
        Route::delete('/courses/{course}/chapters/{chapter}', [AdminController::class, 'destroyChapter'])->name('courses.chapters.destroy');

        // Chapter video management
        Route::post('/courses/{course}/chapters/{chapter}/videos', [AdminController::class, 'storeChapterVideo'])->name('courses.chapters.videos.store');
        Route::delete('/courses/{course}/chapters/{chapter}/videos/{video}', [AdminController::class, 'destroyChapterVideo'])->name('courses.chapters.videos.destroy');

        // Course resource management
        Route::post('/courses/{course}/resources', [AdminController::class, 'storeResource'])->name('courses.resources.store');
        Route::delete('/courses/{course}/resources/{resource}', [AdminController::class, 'destroyResource'])->name('courses.resources.destroy');

        // Picture management
        Route::post('/pictures/{type}/{id}', [PictureController::class, 'store'])->name('pictures.store');
        Route::delete('/pictures/{picture}', [PictureController::class, 'destroy'])->name('pictures.destroy');

        Route::get('/bootcamps', [AdminController::class, 'bootcamps'])->name('bootcamps');
        Route::get('/bootcamps/new', [AdminController::class, 'createBootcampForm'])->name('bootcamps.new');
        Route::post('/bootcamps', [AdminController::class, 'storeBootcamp'])->name('bootcamps.store');
        Route::get('/bootcamps/{bootcamp}/manage', [AdminController::class, 'manageBootcamp'])->name('bootcamps.manage');
        Route::patch('/bootcamps/{bootcamp}', [AdminController::class, 'updateBootcamp'])->name('bootcamps.update');
        Route::post('/bootcamps/{bootcamp}/sessions', [AdminController::class, 'storeSession'])->name('bootcamps.sessions.store');
        Route::delete('/bootcamps/{bootcamp}', [AdminController::class, 'destroyBootcamp'])->name('bootcamps.destroy');

        Route::get('/events', [AdminController::class, 'events'])->name('events');
        Route::get('/events/new', [AdminController::class, 'createEventForm'])->name('events.new');
        Route::post('/events', [AdminController::class, 'storeEvent'])->name('events.store');
        Route::get('/events/{event}/manage', [AdminController::class, 'manageEvent'])->name('events.manage');
        Route::patch('/events/{event}', [AdminController::class, 'updateEvent'])->name('events.update');
        Route::delete('/events/{event}', [AdminController::class, 'destroyEvent'])->name('events.destroy');

        Route::get('/options', [OptionController::class, 'index'])->name('options');
        Route::post('/options', [OptionController::class, 'store'])->name('options.store');
        Route::patch('/options/{option}', [OptionController::class, 'update'])->name('options.update');
        Route::delete('/options/{option}', [OptionController::class, 'destroy'])->name('options.destroy');

        // Course Quiz Management
        Route::get('/quizzes', [App\Http\Controllers\Admin\QuizController::class, 'index'])->name('quizzes');
        Route::get('/quizzes/results', [App\Http\Controllers\Admin\QuizController::class, 'allResults'])->name('quizzes.all-results');
        Route::get('/quizzes/results/export-csv', [App\Http\Controllers\Admin\QuizController::class, 'exportAllCsv'])->name('quizzes.all-results.export-csv');
        Route::get('/quizzes/results/export-pdf', [App\Http\Controllers\Admin\QuizController::class, 'exportAllPdf'])->name('quizzes.all-results.export-pdf');
        Route::get('/quizzes/create', [App\Http\Controllers\Admin\QuizController::class, 'create'])->name('quizzes.create');
        Route::post('/quizzes', [App\Http\Controllers\Admin\QuizController::class, 'store'])->name('quizzes.store');
        Route::get('/quizzes/{quiz}/edit', [App\Http\Controllers\Admin\QuizController::class, 'edit'])->name('quizzes.edit');
        Route::put('/quizzes/{quiz}', [App\Http\Controllers\Admin\QuizController::class, 'update'])->name('quizzes.update');
        Route::delete('/quizzes/{quiz}', [App\Http\Controllers\Admin\QuizController::class, 'destroy'])->name('quizzes.destroy');
        Route::get('/quizzes/{quiz}/results', [App\Http\Controllers\Admin\QuizController::class, 'results'])->name('quizzes.results');
        Route::get('/quizzes/{quiz}/results/export-csv', [App\Http\Controllers\Admin\QuizController::class, 'exportCsv'])->name('quizzes.results.export-csv');
        Route::get('/quizzes/{quiz}/results/export-pdf', [App\Http\Controllers\Admin\QuizController::class, 'exportPdf'])->name('quizzes.results.export-pdf');

        // Legacy Global Quiz -> redirect to Manage SIAP
        Route::get('/global-quiz', [GlobalQuizController::class, 'redirectToSiap'])->name('global-quiz');
        Route::post('/global-quiz/config', [GlobalQuizController::class, 'updateConfig'])->name('global-quiz.config.update');
        Route::post('/global-quiz/store', [GlobalQuizController::class, 'store'])->name('global-quiz.store');
        Route::post('/global-quiz/promos', [GlobalQuizController::class, 'storePromo'])->name('global-quiz.promos.store');
        Route::post('/global-quiz/promos/{promo}/toggle', [GlobalQuizController::class, 'togglePromo'])->name('global-quiz.promos.toggle');
        Route::delete('/global-quiz/promos/{promo}', [GlobalQuizController::class, 'destroyPromo'])->name('global-quiz.promos.destroy');
        Route::get('/global-quiz/results/export-csv', [GlobalQuizController::class, 'exportCsv'])->name('global-quiz.results.export-csv');
        Route::get('/global-quiz/results/export-pdf', [GlobalQuizController::class, 'exportPdf'])->name('global-quiz.results.export-pdf');

        // Quiz Questions Management
        Route::get('/quizzes/{quiz}/questions', [App\Http\Controllers\Admin\QuizController::class, 'questions'])->name('quizzes.questions');
        Route::post('/quizzes/{quiz}/questions', [App\Http\Controllers\Admin\QuizController::class, 'addQuestion'])->name('quizzes.questions.add');
        Route::put('/quizzes/{quiz}/questions/{question}', [App\Http\Controllers\Admin\QuizController::class, 'updateQuestion'])->name('quizzes.questions.update');
        Route::delete('/quizzes/{quiz}/questions/{question}', [App\Http\Controllers\Admin\QuizController::class, 'deleteQuestion'])->name('quizzes.questions.delete');

        // Quiz Answers Management
        Route::post('/quizzes/{quiz}/questions/{question}/answers', [App\Http\Controllers\Admin\QuizController::class, 'addAnswer'])->name('quizzes.answers.add');
        Route::put('/quizzes/{quiz}/questions/{question}/answers/{answer}', [App\Http\Controllers\Admin\QuizController::class, 'updateAnswer'])->name('quizzes.answers.update');
        Route::delete('/quizzes/{quiz}/questions/{question}/answers/{answer}', [App\Http\Controllers\Admin\QuizController::class, 'deleteAnswer'])->name('quizzes.answers.delete');

        // Content Moderation
        Route::get('/content/courses/pending', [AdminController::class, 'pendingCourses'])->name('content.courses.pending');
        Route::post('/content/courses/{course}/approve', [AdminController::class, 'approveCourse'])->name('content.courses.approve');
        Route::post('/content/courses/{course}/reject', [AdminController::class, 'rejectCourse'])->name('content.courses.reject');

        Route::get('/content/bootcamps/pending', [AdminController::class, 'pendingBootcamps'])->name('content.bootcamps.pending');
        Route::post('/content/bootcamps/{bootcamp}/approve', [AdminController::class, 'approveBootcamp'])->name('content.bootcamps.approve');
        Route::post('/content/bootcamps/{bootcamp}/reject', [AdminController::class, 'rejectBootcamp'])->name('content.bootcamps.reject');

        Route::get('/content/events/pending', [AdminController::class, 'pendingEvents'])->name('content.events.pending');
        Route::post('/content/events/{event}/approve', [AdminController::class, 'approveEvent'])->name('content.events.approve');
        Route::post('/content/events/{event}/reject', [AdminController::class, 'rejectEvent'])->name('content.events.reject');
    });

    // ── Superadmin-only ──────────────────────────────────────────────────────
    Route::middleware(['auth', 'superadmin'])->prefix('superadmin')->name('superadmin.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        // User Management
        Route::get('/users', [DashboardController::class, 'users'])->name('users');
        Route::get('/users/{user}/edit', [DashboardController::class, 'editUser'])->name('users.edit');
        Route::put('/users/{user}', [DashboardController::class, 'updateUser'])->name('users.update');
        Route::patch('/users/{user}/role', [DashboardController::class, 'changeRole'])->name('users.role');
        Route::delete('/users/{user}', [DashboardController::class, 'destroyUser'])->name('users.destroy');

        // Audit Logs
        Route::get('/audit-logs', [DashboardController::class, 'auditLogs'])->name('audit-logs');
        Route::get('/audit-logs/{log}', [DashboardController::class, 'auditLogDetail'])->name('audit-log-detail');

        // System Stats
        Route::get('/stats', [DashboardController::class, 'systemStats'])->name('system-stats');
    });

    // ── Keuangan-only ─────────────────────────────────────────────────────────
    Route::middleware(['auth', 'keuangan'])->prefix('keuangan')->name('keuangan.')->group(function () {
        Route::get('/dashboard', [App\Http\Controllers\Keuangan\DashboardController::class, 'index'])->name('dashboard');

        // Verifikasi Pembayaran
        Route::get('/verifikasi', [App\Http\Controllers\Keuangan\DashboardController::class, 'verifications'])->name('verifications');
        Route::get('/verifikasi/{verification}', [App\Http\Controllers\Keuangan\DashboardController::class, 'showVerification'])->name('verifications.show');
        Route::post('/verifikasi/{verification}/approve', [App\Http\Controllers\Keuangan\DashboardController::class, 'approveVerification'])->name('verifications.approve');
        Route::post('/verifikasi/{verification}/reject', [App\Http\Controllers\Keuangan\DashboardController::class, 'rejectVerification'])->name('verifications.reject');

        // Laporan
        Route::get('/laporan', [App\Http\Controllers\Keuangan\DashboardController::class, 'reports'])->name('reports');
        Route::get('/laporan/export', [App\Http\Controllers\Keuangan\DashboardController::class, 'exportReport'])->name('reports.export');

        // Enrollments
        Route::get('/enrollments', [App\Http\Controllers\Keuangan\DashboardController::class, 'enrollments'])->name('enrollments');
    });

    // ── Marketing-only ─────────────────────────────────────────────────────────
    Route::middleware(['auth', 'marketing'])->prefix('marketing')->name('marketing.')->group(function () {
        Route::get('/dashboard', [App\Http\Controllers\Marketing\DashboardController::class, 'index'])->name('dashboard');

        // Promo Codes
        Route::get('/promo-codes', [App\Http\Controllers\Marketing\DashboardController::class, 'promoCodes'])->name('promo-codes');
        Route::get('/promo-codes/create', [App\Http\Controllers\Marketing\DashboardController::class, 'createPromoCode'])->name('promo-codes.create');
        Route::post('/promo-codes', [App\Http\Controllers\Marketing\DashboardController::class, 'storePromoCode'])->name('promo-codes.store');
        Route::get('/promo-codes/{promo}/edit', [App\Http\Controllers\Marketing\DashboardController::class, 'editPromoCode'])->name('promo-codes.edit');
        Route::put('/promo-codes/{promo}', [App\Http\Controllers\Marketing\DashboardController::class, 'updatePromoCode'])->name('promo-codes.update');
        Route::delete('/promo-codes/{promo}', [App\Http\Controllers\Marketing\DashboardController::class, 'destroyPromoCode'])->name('promo-codes.destroy');
        Route::post('/promo-codes/{promo}/toggle', [App\Http\Controllers\Marketing\DashboardController::class, 'togglePromoCode'])->name('promo-codes.toggle');

        // Analytics
        Route::get('/analytics', [App\Http\Controllers\Marketing\DashboardController::class, 'analytics'])->name('analytics');

        // API for code generation
        Route::get('/promo-codes/generate', [App\Http\Controllers\Marketing\DashboardController::class, 'generateCode'])->name('promo-codes.generate');
    });

    // ── Mentor-only ───────────────────────────────────────────────────────────
    Route::middleware(['auth', 'mentor'])->prefix('mentor')->name('mentor.')->group(function () {
        Route::get('/dashboard', [App\Http\Controllers\Mentor\DashboardController::class, 'index'])->name('dashboard');

        // Mentor Profile (Edit Biodata)
        Route::get('/profile/edit', [MentorProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [MentorProfileController::class, 'update'])->name('profile.update');

        // My Courses
        Route::get('/courses', [App\Http\Controllers\Mentor\DashboardController::class, 'myCourses'])->name('my-courses');
        Route::get('/courses/{course}', [App\Http\Controllers\Mentor\DashboardController::class, 'courseDetail'])->name('course-detail');

        // Mentor Course Management (Create/Edit)
        Route::get('/manage/courses', [MentorCourseController::class, 'index'])->name('courses.index');
        Route::get('/manage/courses/create', [MentorCourseController::class, 'create'])->name('courses.create');
        Route::post('/manage/courses', [MentorCourseController::class, 'store'])->name('courses.store');
        Route::get('/manage/courses/{course}/edit', [MentorCourseController::class, 'edit'])->name('courses.edit');
        Route::patch('/manage/courses/{course}', [MentorCourseController::class, 'update'])->name('courses.update');
        Route::delete('/manage/courses/{course}', [MentorCourseController::class, 'destroy'])->name('courses.destroy');

        // Course Chapter Management
        Route::post('/manage/courses/{course}/chapters', [MentorCourseController::class, 'storeChapter'])->name('courses.chapters.store');
        Route::patch('/manage/courses/{course}/chapters/{chapter}', [MentorCourseController::class, 'updateChapter'])->name('courses.chapters.update');
        Route::delete('/manage/courses/{course}/chapters/{chapter}', [MentorCourseController::class, 'destroyChapter'])->name('courses.chapters.destroy');

        // Course Video Management
        Route::post('/manage/courses/{course}/chapters/{chapter}/videos', [MentorCourseController::class, 'storeChapterVideo'])->name('courses.chapters.videos.store');
        Route::delete('/manage/courses/{course}/chapters/{chapter}/videos/{video}', [MentorCourseController::class, 'destroyChapterVideo'])->name('courses.chapters.videos.destroy');

        // Course Resource Management
        Route::post('/manage/courses/{course}/resources', [MentorCourseController::class, 'storeResource'])->name('courses.resources.store');
        Route::delete('/manage/courses/{course}/resources/{resource}', [MentorCourseController::class, 'destroyResource'])->name('courses.resources.destroy');

        // My Students
        Route::get('/students', [App\Http\Controllers\Mentor\DashboardController::class, 'myStudents'])->name('students');
        Route::get('/students/{student}', [App\Http\Controllers\Mentor\DashboardController::class, 'studentDetail'])->name('student-detail');

        // Feedback
        Route::get('/feedback', [App\Http\Controllers\Mentor\DashboardController::class, 'feedback'])->name('feedback');

        // Mentor Bootcamp Management
        Route::get('/bootcamps', [MentorBootcampController::class, 'index'])->name('bootcamps.index');
        Route::get('/bootcamps/create', [MentorBootcampController::class, 'create'])->name('bootcamps.create');
        Route::post('/bootcamps', [MentorBootcampController::class, 'store'])->name('bootcamps.store');
        Route::get('/bootcamps/{bootcamp}/edit', [MentorBootcampController::class, 'edit'])->name('bootcamps.edit');
        Route::patch('/bootcamps/{bootcamp}', [MentorBootcampController::class, 'update'])->name('bootcamps.update');
        Route::delete('/bootcamps/{bootcamp}', [MentorBootcampController::class, 'destroy'])->name('bootcamps.destroy');

        // Bootcamp Session Management
        Route::post('/bootcamps/{bootcamp}/sessions', [MentorBootcampController::class, 'storeSession'])->name('bootcamps.sessions.store');
        Route::patch('/bootcamps/{bootcamp}/sessions/{session}', [MentorBootcampController::class, 'updateSession'])->name('bootcamps.sessions.update');
        Route::delete('/bootcamps/{bootcamp}/sessions/{session}', [MentorBootcampController::class, 'destroySession'])->name('bootcamps.sessions.destroy');

        // Bootcamp Attendance (Ticket Scanner)
        Route::get('/bootcamps/{bootcamp}/attendance', [MentorBootcampController::class, 'attendance'])->name('bootcamps.attendance');
        Route::post('/bootcamps/{bootcamp}/generate-codes', [MentorBootcampController::class, 'generateCodes'])->name('bootcamps.generate-codes');
        Route::post('/bootcamps/scan-code', [MentorBootcampController::class, 'scanCode'])->name('bootcamps.scan-code');

        // Mentor Events
        Route::get('/events', [MentorEventController::class, 'index'])->name('events');
        Route::get('/events/create', [MentorEventController::class, 'create'])->name('events.create');
        Route::post('/events', [MentorEventController::class, 'store'])->name('events.store');
        Route::get('/events/{event}/edit', [MentorEventController::class, 'edit'])->name('events.edit');
        Route::put('/events/{event}', [MentorEventController::class, 'update'])->name('events.update');
        Route::get('/events/{event}/registrations', [MentorEventController::class, 'registrations'])->name('events.registrations');
        Route::post('/events/{event}/registrations/{registration}/attended', [MentorEventController::class, 'markAttended'])->name('events.registrations.attended');

        // Event Ticket Scanner
        Route::get('/events/{event}/scanner', [MentorEventController::class, 'ticketScanner'])->name('events.scanner');
        Route::post('/events/{event}/scan-ticket', [MentorEventController::class, 'scanTicket'])->name('events.scan-ticket');

        // Mentor Attendance (Legacy route for backward compatibility)
        Route::get('/attendance/{bootcampId}', [MentorAttendanceController::class, 'index'])->name('attendance');
        Route::post('/attendance/{bootcampId}/generate-codes', [MentorAttendanceController::class, 'generateCodes'])->name('attendance.generate-codes');
        Route::post('/attendance/scan-code', [MentorAttendanceController::class, 'scanCode'])->name('attendance.scan-code');

        // Mentor Quiz Management
        Route::get('/quizzes', [MentorQuizController::class, 'index'])->name('quizzes.index');
        Route::get('/quizzes/results', [MentorQuizController::class, 'allResults'])->name('quizzes.all-results');
        Route::get('/quizzes/results/export-csv', [MentorQuizController::class, 'exportAllCsv'])->name('quizzes.all-results.export-csv');
        Route::get('/quizzes/results/export-pdf', [MentorQuizController::class, 'exportAllPdf'])->name('quizzes.all-results.export-pdf');
        Route::get('/quizzes/create', [MentorQuizController::class, 'create'])->name('quizzes.create');
        Route::post('/quizzes', [MentorQuizController::class, 'store'])->name('quizzes.store');
        Route::get('/quizzes/{quiz}/edit', [MentorQuizController::class, 'edit'])->name('quizzes.edit');
        Route::patch('/quizzes/{quiz}', [MentorQuizController::class, 'update'])->name('quizzes.update');
        Route::delete('/quizzes/{quiz}', [MentorQuizController::class, 'destroy'])->name('quizzes.destroy');
        Route::get('/quizzes/{quiz}/results', [MentorQuizController::class, 'results'])->name('quizzes.results');
        Route::get('/quizzes/{quiz}/results/export-csv', [MentorQuizController::class, 'exportCsv'])->name('quizzes.results.export-csv');
        Route::get('/quizzes/{quiz}/results/export-pdf', [MentorQuizController::class, 'exportPdf'])->name('quizzes.results.export-pdf');

        // Quiz Questions Management
        Route::get('/quizzes/{quiz}/questions', [MentorQuizController::class, 'questions'])->name('quizzes.questions');
        Route::post('/quizzes/{quiz}/questions', [MentorQuizController::class, 'addQuestion'])->name('quizzes.questions.add');
        Route::patch('/quizzes/{quiz}/questions/{question}', [MentorQuizController::class, 'updateQuestion'])->name('quizzes.questions.update');
        Route::delete('/quizzes/{quiz}/questions/{question}', [MentorQuizController::class, 'deleteQuestion'])->name('quizzes.questions.delete');

        // Quiz Answers Management
        Route::post('/quizzes/{quiz}/questions/{question}/answers', [MentorQuizController::class, 'addAnswer'])->name('quizzes.answers.add');
        Route::patch('/quizzes/{quiz}/questions/{question}/answers/{answer}', [MentorQuizController::class, 'updateAnswer'])->name('quizzes.answers.update');
        Route::delete('/quizzes/{quiz}/questions/{question}/answers/{answer}', [MentorQuizController::class, 'deleteAnswer'])->name('quizzes.answers.delete');

        // Mentor Session Management
        Route::get('/sessions', [MentorSessionCtrl::class, 'index'])->name('sessions.index');
        Route::patch('/sessions/{session}/accept', [MentorSessionCtrl::class, 'accept'])->name('sessions.accept');
        Route::patch('/sessions/{session}/reject', [MentorSessionCtrl::class, 'reject'])->name('sessions.reject');
        Route::patch('/sessions/{session}/complete', [MentorSessionCtrl::class, 'complete'])->name('sessions.complete');
    });
};

// ── Domain-aware Route Registration ──────────────────────────────────────────
$mainDomain = trim((string) config('app.domain', ''));
$siapDomain = trim((string) config('app.siap_domain', ''));
$useSiapSubdomain = $siapDomain !== '' && $mainDomain !== '' && strcasecmp($siapDomain, $mainDomain) !== 0;

if ($useSiapSubdomain) {
    Route::domain($siapDomain)->name('siap.')->group($registerSiapPublicRoutes);

    Route::domain($siapDomain)
        ->middleware(['auth', 'admin'])
        ->prefix('admin')
        ->name('admin.siap.')
        ->group($registerSiapAdminRoutes);

    Route::domain($mainDomain)->group(function () use ($registerMainRoutes) {
        $registerMainRoutes();

        // Legacy 301 redirects from 1langkah.com/siap/* and 1langkah.com/admin/siap/*
        Route::get('/siap/{any?}', [LegacySiapRedirectController::class, 'redirectPublic'])->where('any', '.*');

        Route::get('/admin/siap/{any?}', [LegacySiapRedirectController::class, 'redirectAdmin'])->where('any', '.*');
    });
} else {
    Route::prefix('siap')->name('siap.')->group($registerSiapPublicRoutes);

    Route::middleware(['auth', 'admin'])
        ->prefix('admin/siap')
        ->name('admin.siap.')
        ->group($registerSiapAdminRoutes);

    $registerMainRoutes();
}
