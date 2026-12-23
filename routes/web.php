<?php

use Inertia\Inertia;
use App\Http\Middleware\CheckAdmin;
use Illuminate\Support\Facades\Route;
use Illuminate\Foundation\Application;
use App\Http\Controllers\PDFController;
use App\Http\Controllers\PstoController;
use App\Http\Controllers\RegionController;
use App\Http\Controllers\AssignatoreesController;
use App\Http\Controllers\CharterPostController;
use App\Http\Controllers\FeedbackReviewController;
use App\Http\Controllers\ShowDateCSFFormController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\SubUnitController;
use App\Http\Controllers\UnitPstoController;
use App\Http\Controllers\SurveyFormController;
use App\Http\Controllers\ServiceUnitController;
use App\Http\Controllers\SubUnitPstoController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        // 'canRegister' => Route::has('register'),
        // 'laravelVersion' => Application::VERSION,
        // 'phpVersion' => PHP_VERSION,
    ]);
});
Route::get('/services/csf/regions', [SurveyFormController::class, 'regions_index'])->name('regions_index');
Route::get('/services/csf/services', [SurveyFormController::class, 'services_index'])->name('services_index');
Route::get('/services/csf/service_units', [SurveyFormController::class, 'service_units_index'])->name('service_units_index');
Route::get('/services/csf/unit/sub-units', [SurveyFormController::class, 'getUnitSubUnits'])->name('getUnitSubUnits');
Route::get('/services/csf/sub-unit/pstos', [SurveyFormController::class, 'getSubUnitPSTO'])->name('getSubUnitPSTO');
Route::get('/services/csf/sub-unit/types', [SurveyFormController::class, 'getSubUnitTypes'])->name('getSubUnitTypes');
// For the "Feedback" form of the Citizen's Charter book: the regions and
// where the survey starts for each...
Route::get('/services/csf/options', [SurveyFormController::class, 'options'])->name('csf_options');
// ...and that address as a QR code, to scan with a phone.
Route::get('/services/csf/qr', [SurveyFormController::class, 'qr'])->name('csf_qr');
Route::get('/services/csf', [SurveyFormController::class, 'index'])->name('csf_form');
Route::get('/form/csf/msg', [SurveyFormController::class, 'msg_index'])->name('msg_index');
// Pinged periodically by the CSF form while it's open so a long fill-out
// session doesn't outlive SESSION_LIFETIME and 419 on submit.
Route::get('/services/csf/keep-alive', fn () => response()->noContent())->name('csf_keep_alive');
// The DOST IX Citizen's Charter is a self-contained page book in public/charter
// (static HTML, not an Inertia page), so this only sends the browser to it.
Route::redirect('/citizens-charter', '/charter/index.html')->name('citizens_charter');
// What is posted on its Bulletin, Events and Others sheets (kept by an admin
// under Libraries > Charter Posts), for the book to show.
Route::get('/citizens-charter/posts', [CharterPostController::class, 'posts'])->name('citizens_charter_posts');
// ...and the picture of one of them (a post on the Others sheet may have one).
Route::get('/citizens-charter/posts/{post}/image', [CharterPostController::class, 'image'])->whereNumber('post')->name('citizens_charter_post_image');
Route::get('captcha/{config?}', '\Mews\Captcha\CaptchaController@getCaptcha')->middleware('web');
// Route::post('/captcha/verify', [SurveyFormController::class, 'verifyCaptcha']);
Route::post('/csf_submission', [SurveyFormController::class, 'store']);


Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {
    Route::middleware([CheckAdmin::class])->group(function () {
        Route::get('/accounts', [AccountController::class, 'index'])->name('accounts');
        Route::post('/accounts/add', [AccountController::class, 'store']);
        Route::post('/accounts/update', [AccountController::class, 'update']);
        Route::post('/accounts/reset-password', [AccountController::class, 'resetPassword']);   
        Route::get('/libraries', function () {
            return Inertia::render('Libraries/Services/Index');
        })->name('libraries');
        Route::get('/regions', [RegionController::class, 'index'])->name('regions');
        Route::post('/regions/add', [RegionController::class, 'store']);
        Route::post('/regions/update', [RegionController::class, 'update']);
        Route::get('/pstos', [PstoController::class, 'index'])->name('pstos');
        Route::post('/pstos/add', [PstoController::class, 'store']);
        Route::post('/pstos/update', [PstoController::class, 'update']);
        Route::post('/pstos/delete', [PstoController::class, 'destroy']);
        Route::post('/services/unit/delete', [ServiceUnitController::class, 'destroyUnit']);
        Route::post('/services/unit/restore', [ServiceUnitController::class, 'restoreUnit']);
        Route::get('/unit-pstos', [UnitPstoController::class, 'index'])->name('unitPstos');
        Route::get('/sub-unit-pstos', [SubUnitPstoController::class, 'index'])->name('subunitPstos');
        Route::post('/unit-pstos/assign', [UnitPstoController::class, 'assignUnitPSTOs']);
        Route::post('/sub-unit-pstos/assign', [SubUnitPstoController::class, 'assignSubUnitPSTOs']);
        Route::get('/assignatorees', [AssignatoreesController::class, 'index'])->name('assignatorees');
        Route::post('/assignatorees/add', [AssignatoreesController::class, 'store']);
        Route::post('/assignatorees/update', [AssignatoreesController::class, 'update']);
        Route::post('/assignatorees/delete', [AssignatoreesController::class, 'destroy']);
        Route::get('/show-date-csf-form', [ShowDateCSFFormController::class, 'index'])->name('showdate');
        Route::post('/show-date-csf-form/update', [ShowDateCSFFormController::class, 'update']);
        Route::get('/charter-posts', [CharterPostController::class, 'index'])->name('charterPosts');
        Route::post('/charter-posts/add', [CharterPostController::class, 'store']);
        Route::post('/charter-posts/update', [CharterPostController::class, 'update']);
        Route::post('/charter-posts/delete', [CharterPostController::class, 'destroy']);
        Route::get('/feedback-review', [FeedbackReviewController::class, 'index'])->name('feedbackReview');
        Route::post('/feedback-review/update', [FeedbackReviewController::class, 'update']);
    });

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/profile', function () {
        return Inertia::render('Profile/Show');
    })->name('profile');
    Route::get('/service_units', [ServiceUnitController::class, 'index'])->name('service_units');
    Route::get('/csf/manual-form', [ServiceUnitController::class, 'printManualCSFForm'])->name('csf_manual_form');
    Route::get('/service/units', [ServiceUnitController::class, 'getServiceUnits']);
    Route::get('/service/pstos', [ServiceUnitController::class, 'getUnitPstos']);
    Route::post('/services/add', [ServiceUnitController::class, 'store']);
    Route::post('/services/unit/add', [ServiceUnitController::class, 'storeUnit']);
    
    Route::get('/service_unit/unit', [ServiceUnitController::class , 'unit_index'])->name('units');
    Route::get('/service_unit/psto', [ServiceUnitController::class , 'psto_index'])->name('psto');
    Route::get('/service_unit/unit-psto', [ServiceUnitController::class , 'unit_psto_index'])->name('unit_psto');
    Route::get('/service_unit/sub-unit-psto', [ServiceUnitController::class , 'sub_unit_psto_index'])->name('sub_unit_psto');
    Route::get('/csi', [ReportController::class , 'index']);
    // The survey link is a modal on Service Units now; old bookmarks go there.
    Route::redirect('/csi/view', '/service_units');
    Route::get('/csi/all-units', [ReportController::class , 'all_units']);
   
    Route::get('/csi/generate/all-units/monthly', [ReportController::class, 'generateAllUnitReports']);
    // Refreshing the page after a POST re-requests the same URL as a GET (this is how
    // Inertia's client-side history push works) -- allow both so that doesn't 405.
    Route::match(['get', 'post'], '/csi/generate', [ReportController::class, 'generateReports']);
    // The pages post the report form to these (see resources/js/openPdf.js): in
    // the address it could pass nginx's limit, "414 Request-URI Too Large".
    // GET still works, for links made before that.
    Route::match(['get', 'post'], '/csi/print/quarter', [ReportController::class, 'printCSIByQuarter'])->name('csi_print_quarter');
    Route::match(['get', 'post'], '/csi/print/year', [ReportController::class, 'printCSIByYear'])->name('csi_print_year');
    Route::match(['get', 'post'], '/csi/print/month', [ReportController::class, 'printCSIByMonth'])->name('csi_print_month');
    Route::match(['get', 'post'], '/csi/print/all-units', [ReportController::class, 'printAllUnits'])->name('csi_print_all_units');
    Route::get('/csi/export/all-units', [ReportController::class, 'exportAllUnits'])->name('csi_export_all_units');



});



