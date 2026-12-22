<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\SiteSettingController;
use App\Http\Controllers\Admin\SiteTextController;
use App\Http\Controllers\Admin\SliderController;
use App\Http\Controllers\Admin\RunningTextController;
use App\Http\Controllers\Admin\MenuController;
use App\Http\Controllers\Admin\PageController as AdminPageController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\PostController as AdminPostController;
use App\Http\Controllers\Admin\GalleryController as AdminGalleryController;
use App\Http\Controllers\Admin\ProgramController as AdminProgramController;
use App\Http\Controllers\Admin\AnnouncementController as AdminAnnouncementController;
use App\Http\Controllers\Admin\DownloadController as AdminDownloadController;
use App\Http\Controllers\Admin\TestimonialController as AdminTestimonialController;
use App\Http\Controllers\Admin\FaqController as AdminFaqController;
use App\Http\Controllers\Admin\ContactController as AdminContactController;
use App\Http\Controllers\Admin\InstitutionContactController as AdminInstitutionContactController;
use App\Http\Controllers\Admin\UpdateController;
use App\Http\Controllers\Admin\NewsImportController;
use App\Http\Controllers\Admin\NewsSourceController;
use App\Http\Controllers\Public\PostController;
use App\Http\Controllers\Public\GalleryController;
use App\Http\Controllers\Public\ContactController;
use App\Http\Controllers\Public\FaqController;
use App\Http\Controllers\Public\DownloadController;
use App\Http\Controllers\Public\ProgramController;
use App\Http\Controllers\Public\AnnouncementController;
use App\Http\Controllers\Public\TestimonialController;
use App\Http\Controllers\PageController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

// Public Routes
Route::get('/', [App\Http\Controllers\HomeController::class, 'index'])->name('home');
Route::get('/bit.ly/{code}', fn (string $code) => redirect()->away('https://bit.ly/' . $code))
    ->where('code', '.*')
    ->name('external.bitly');

// Posts Routes
Route::get('/posts', [PostController::class, 'index'])->name('posts.index');
Route::get('/posts/{slug}', [PostController::class, 'show'])->name('posts.show');

// Gallery Routes
Route::get('/galleries', [GalleryController::class, 'index'])->name('galleries.index');
Route::get('/galleries/{slug}', [GalleryController::class, 'show'])->name('galleries.show');

// Contact Routes
Route::get('/contacts', [ContactController::class, 'index'])->name('contacts.index');
Route::post('/contacts', [ContactController::class, 'store'])->middleware('throttle:contact')->name('contacts.store');

// FAQ Routes
Route::get('/faqs', [FaqController::class, 'index'])->name('faqs.index');

// Download Routes
Route::get('/downloads', [DownloadController::class, 'index'])->name('downloads.index');
Route::get('/downloads/{id}/download', [DownloadController::class, 'download'])->name('downloads.download');

// Program Routes
Route::get('/programs', [ProgramController::class, 'index'])->name('programs.index');
Route::get('/programs/{slug}', [ProgramController::class, 'show'])->name('programs.show');

// Announcement Routes
Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
Route::get('/announcements/{slug}', [AnnouncementController::class, 'show'])->name('announcements.show');

// Testimonial Routes
Route::get('/testimonials', [TestimonialController::class, 'index'])->name('testimonials.index');

// Static Pages
Route::get('/tentang-kami', [PageController::class, 'about'])->name('pages.about');
Route::get('/vision-mission', [PageController::class, 'visionMission'])->name('pages.vision-mission');

// Indonesian URL aliases
Route::get('/program', [ProgramController::class, 'index'])->name('program.index');
Route::get('/berita', [PostController::class, 'index'])->name('berita.index');
Route::get('/galeri', [GalleryController::class, 'index'])->name('galeri.index');
Route::get('/download', [DownloadController::class, 'index'])->name('download.index');
Route::get('/kontak', [ContactController::class, 'index'])->name('kontak.index');

// Custom Auth Routes (hanya login dan logout) - URL tersembunyi untuk keamanan
// URL login diubah untuk mencegah brute force dan scanning
Route::get('/masuk-admin', [App\Http\Controllers\Auth\LoginController::class, 'showLoginForm'])->name('login');
Route::post('/masuk-admin', [App\Http\Controllers\Auth\LoginController::class, 'login'])->middleware('throttle:5,1');
Route::post('/logout', [App\Http\Controllers\Auth\LoginController::class, 'logout'])->name('logout');

// Admin Routes - guest yang akses /admin dapat 404 (URL login harus diketik manual)
Route::prefix('admin')->middleware(['admin.hidden', 'auth'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('admin.dashboard');
    Route::view('panduan', 'admin.guide')->name('admin.guide');

    // Pembaruan website dari GitHub
    Route::get('pembaruan', [UpdateController::class, 'index'])->name('admin.update.index');
    Route::post('pembaruan', [UpdateController::class, 'store'])->middleware('throttle:5,1')->name('admin.update.store');
    Route::get('pembaruan/status', [UpdateController::class, 'status'])->middleware('throttle:30,1')->name('admin.update.status');
    Route::post('pembaruan/cek', [UpdateController::class, 'check'])->middleware('throttle:10,1')->name('admin.update.check');
    
    // Site Settings
    Route::resource('site-settings', SiteSettingController::class)->only(['index', 'update'])->names([
        'index' => 'admin.site-settings.index',
        'update' => 'admin.site-settings.update'
    ]);
    Route::post('site-settings/reset-theme', [SiteSettingController::class, 'resetTheme'])->name('admin.site-settings.reset-theme');
    Route::post('change-password', [SiteSettingController::class, 'changePassword'])->name('admin.change-password');
    
    // Teks halaman publik
    Route::get('site-texts', [SiteTextController::class, 'index'])->name('admin.site-texts.index');
    Route::put('site-texts', [SiteTextController::class, 'update'])->name('admin.site-texts.update');

    // Image Upload
    Route::post('upload-image', [App\Http\Controllers\Admin\ImageUploadController::class, 'upload'])->name('upload-image');
    
    // Sliders
    Route::resource('sliders', SliderController::class)->names([
        'index' => 'admin.sliders.index',
        'create' => 'admin.sliders.create',
        'store' => 'admin.sliders.store',
        'show' => 'admin.sliders.show',
        'edit' => 'admin.sliders.edit',
        'update' => 'admin.sliders.update',
        'destroy' => 'admin.sliders.destroy'
    ]);
    
    // Running Texts
    Route::resource('running-texts', RunningTextController::class)->names([
        'index' => 'admin.running-texts.index',
        'create' => 'admin.running-texts.create',
        'store' => 'admin.running-texts.store',
        'show' => 'admin.running-texts.show',
        'edit' => 'admin.running-texts.edit',
        'update' => 'admin.running-texts.update',
        'destroy' => 'admin.running-texts.destroy'
    ]);
    
    // Menus
    Route::resource('menus', MenuController::class)->names([
        'index' => 'admin.menus.index',
        'create' => 'admin.menus.create',
        'store' => 'admin.menus.store',
        'show' => 'admin.menus.show',
        'edit' => 'admin.menus.edit',
        'update' => 'admin.menus.update',
        'destroy' => 'admin.menus.destroy'
    ]);
    
    // Quick Links (Akses Cepat)
    Route::resource('quick-links', \App\Http\Controllers\Admin\QuickLinkController::class)->except(['show'])->names([
        'index' => 'admin.quick-links.index',
        'create' => 'admin.quick-links.create',
        'store' => 'admin.quick-links.store',
        'edit' => 'admin.quick-links.edit',
        'update' => 'admin.quick-links.update',
        'destroy' => 'admin.quick-links.destroy'
    ]);

    // Institution Contacts (CP Lembaga)
    Route::resource('institution-contacts', AdminInstitutionContactController::class)->except(['show'])->names([
        'index' => 'admin.institution-contacts.index',
        'create' => 'admin.institution-contacts.create',
        'store' => 'admin.institution-contacts.store',
        'edit' => 'admin.institution-contacts.edit',
        'update' => 'admin.institution-contacts.update',
        'destroy' => 'admin.institution-contacts.destroy'
    ]);
    
    // Pages
    Route::resource('pages', AdminPageController::class)->names([
        'index' => 'admin.pages.index',
        'create' => 'admin.pages.create',
        'store' => 'admin.pages.store',
        'show' => 'admin.pages.show',
        'edit' => 'admin.pages.edit',
        'update' => 'admin.pages.update',
        'destroy' => 'admin.pages.destroy'
    ]);
    
    // Categories
    Route::resource('categories', CategoryController::class)->names([
        'index' => 'admin.categories.index',
        'create' => 'admin.categories.create',
        'store' => 'admin.categories.store',
        'show' => 'admin.categories.show',
        'edit' => 'admin.categories.edit',
        'update' => 'admin.categories.update',
        'destroy' => 'admin.categories.destroy'
    ]);
    
    // Ambil berita dari situs resmi (masuk sebagai draf)
    Route::get('ambil-berita', [NewsImportController::class, 'index'])->name('admin.news-import.index');
    Route::post('ambil-berita', [NewsImportController::class, 'store'])->middleware('throttle:6,1')->name('admin.news-import.store');

    // Sumber berita: tambah dari URL (deteksi otomatis), aktif/nonaktif, hapus
    Route::get('sumber-berita', [NewsSourceController::class, 'index'])->name('admin.news-sources.index');
    Route::post('sumber-berita/periksa', [NewsSourceController::class, 'check'])->middleware('throttle:10,1')->name('admin.news-sources.check');
    Route::post('sumber-berita', [NewsSourceController::class, 'store'])->name('admin.news-sources.store');
    Route::post('sumber-berita/{key}/aktif', [NewsSourceController::class, 'toggle'])->where('key', '[a-z0-9-]+')->name('admin.news-sources.toggle');
    Route::delete('sumber-berita/{newsSource}', [NewsSourceController::class, 'destroy'])->whereNumber('newsSource')->name('admin.news-sources.destroy');

    // Posts
    Route::post('admin-posts/hapus-massal', [AdminPostController::class, 'bulkDestroy'])->name('admin.admin-posts.bulk-destroy');
    Route::resource('admin-posts', AdminPostController::class)
        ->parameters(['admin-posts' => 'post'])
        ->names([
        'index' => 'admin.admin-posts.index',
        'create' => 'admin.admin-posts.create',
        'store' => 'admin.admin-posts.store',
        'show' => 'admin.admin-posts.show',
        'edit' => 'admin.admin-posts.edit',
        'update' => 'admin.admin-posts.update',
        'destroy' => 'admin.admin-posts.destroy'
    ]);
    
    // Galleries
    Route::resource('galleries', AdminGalleryController::class)->names([
        'index' => 'admin.galleries.index',
        'create' => 'admin.galleries.create',
        'store' => 'admin.galleries.store',
        'show' => 'admin.galleries.show',
        'edit' => 'admin.galleries.edit',
        'update' => 'admin.galleries.update',
        'destroy' => 'admin.galleries.destroy'
    ]);
    
    // Programs
    // Use clean route parameter name so forms can pass `$program` or `$program->id`
    Route::resource('admin-programs', AdminProgramController::class)
        ->parameters(['admin-programs' => 'program'])
        ->names([
        'index' => 'admin.admin-programs.index',
        'create' => 'admin.admin-programs.create',
        'store' => 'admin.admin-programs.store',
        'show' => 'admin.admin-programs.show',
        'edit' => 'admin.admin-programs.edit',
        'update' => 'admin.admin-programs.update',
        'destroy' => 'admin.admin-programs.destroy'
    ]);
    
    // Announcements
    Route::resource('announcements', AdminAnnouncementController::class)->names([
        'index' => 'admin.announcements.index',
        'create' => 'admin.announcements.create',
        'store' => 'admin.announcements.store',
        'show' => 'admin.announcements.show',
        'edit' => 'admin.announcements.edit',
        'update' => 'admin.announcements.update',
        'destroy' => 'admin.announcements.destroy'
    ]);
    
    // Downloads
    Route::resource('downloads', AdminDownloadController::class)->names([
        'index' => 'admin.downloads.index',
        'create' => 'admin.downloads.create',
        'store' => 'admin.downloads.store',
        'show' => 'admin.downloads.show',
        'edit' => 'admin.downloads.edit',
        'update' => 'admin.downloads.update',
        'destroy' => 'admin.downloads.destroy'
    ]);
    
    // Testimonials
    Route::resource('testimonials', AdminTestimonialController::class)->names([
        'index' => 'admin.testimonials.index',
        'create' => 'admin.testimonials.create',
        'store' => 'admin.testimonials.store',
        'show' => 'admin.testimonials.show',
        'edit' => 'admin.testimonials.edit',
        'update' => 'admin.testimonials.update',
        'destroy' => 'admin.testimonials.destroy'
    ]);
    
    // Statistics
    Route::resource('statistics', App\Http\Controllers\Admin\StatisticController::class)->names([
        'index' => 'admin.statistics.index',
        'create' => 'admin.statistics.create',
        'store' => 'admin.statistics.store',
        'show' => 'admin.statistics.show',
        'edit' => 'admin.statistics.edit',
        'update' => 'admin.statistics.update',
        'destroy' => 'admin.statistics.destroy'
    ]);
    
    // Features
    Route::resource('features', App\Http\Controllers\Admin\FeatureController::class)->names([
        'index' => 'admin.features.index',
        'create' => 'admin.features.create',
        'store' => 'admin.features.store',
        'show' => 'admin.features.show',
        'edit' => 'admin.features.edit',
        'update' => 'admin.features.update',
        'destroy' => 'admin.features.destroy'
    ]);
    
    // FAQs
    Route::resource('faqs', AdminFaqController::class)->names([
        'index' => 'admin.faqs.index',
        'create' => 'admin.faqs.create',
        'store' => 'admin.faqs.store',
        'show' => 'admin.faqs.show',
        'edit' => 'admin.faqs.edit',
        'update' => 'admin.faqs.update',
        'destroy' => 'admin.faqs.destroy'
    ]);
    
    // Contacts
    Route::resource('contacts', AdminContactController::class)->only(['index', 'show', 'destroy'])->names([
        'index' => 'admin.contacts.index',
        'show' => 'admin.contacts.show',
        'destroy' => 'admin.contacts.destroy'
    ]);
    Route::patch('contacts/{contact}/mark-read', [AdminContactController::class, 'markAsRead'])->name('admin.contacts.mark-read');
    
    // Comments Management
    Route::resource('comments', App\Http\Controllers\Admin\CommentController::class)->except(['create', 'show'])->names([
        'index' => 'admin.comments.index',
        'edit' => 'admin.comments.edit',
        'update' => 'admin.comments.update',
        'destroy' => 'admin.comments.destroy'
    ]);
    Route::patch('comments/{comment}/approve', [App\Http\Controllers\Admin\CommentController::class, 'approve'])->name('admin.comments.approve');
    Route::patch('comments/{comment}/reject', [App\Http\Controllers\Admin\CommentController::class, 'reject'])->name('admin.comments.reject');
    Route::post('comments/bulk-approve', [App\Http\Controllers\Admin\CommentController::class, 'bulkApprove'])->name('admin.comments.bulk-approve');
    Route::post('comments/bulk-reject', [App\Http\Controllers\Admin\CommentController::class, 'bulkReject'])->name('admin.comments.bulk-reject');
    Route::post('comments/bulk-delete', [App\Http\Controllers\Admin\CommentController::class, 'bulkDelete'])->name('admin.comments.bulk-delete');
});

// Social Features Routes
Route::prefix('api/social')->group(function () {
    Route::post('/like', [App\Http\Controllers\SocialController::class, 'toggleLike'])->middleware('throttle:likes')->name('social.like');
    Route::post('/comment', [App\Http\Controllers\SocialController::class, 'storeComment'])->middleware('throttle:comments')->name('social.comment');
    Route::get('/comments', [App\Http\Controllers\SocialController::class, 'getComments'])->middleware('throttle:social-read')->name('social.comments');
    Route::get('/check-like', [App\Http\Controllers\SocialController::class, 'checkLike'])->middleware('throttle:social-read')->name('social.check-like');
});

// Static Pages Routes (must be last to avoid conflicts)
Route::get('/{slug}', [PageController::class, 'show'])->name('pages.show');
