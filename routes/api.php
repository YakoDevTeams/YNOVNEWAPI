<?php

use App\Http\Controllers\Api\Ynov\AgenceController;
use App\Http\Controllers\Api\Ynov\AuditLogController;
use App\Http\Controllers\Api\Ynov\AuthController;
use App\Http\Controllers\Api\Ynov\DeviceController;
use App\Http\Controllers\Api\Ynov\DocumentRequisController;
use App\Http\Controllers\Api\Ynov\EmailVerificationController;
use App\Http\Controllers\Api\Ynov\Esouscription\ActeurController;
use App\Http\Controllers\Api\Ynov\Esouscription\CheckController;
use App\Http\Controllers\Api\Ynov\Esouscription\ContratActeurController;
use App\Http\Controllers\Api\Ynov\Esouscription\ContratController;
use App\Http\Controllers\Api\Ynov\Esouscription\DocumentController;
use App\Http\Controllers\Api\Ynov\Esouscription\DraftPropoController;
use App\Http\Controllers\Api\Ynov\Esouscription\ParamController;
use App\Http\Controllers\Api\Ynov\Esouscription\PropositionController;
use App\Http\Controllers\Api\Ynov\Esouscription\SanteController;
use App\Http\Controllers\Api\Ynov\Esouscription\ValidationController;
use App\Http\Controllers\Api\Ynov\EspaceClient\CustomerController;
use App\Http\Controllers\Api\Ynov\DeployHookController;
use App\Http\Controllers\Api\Ynov\FaqCategoryController;
use App\Http\Controllers\Api\Ynov\FaqController;
use App\Http\Controllers\Api\Ynov\FreezeController;
use App\Http\Controllers\Api\Ynov\GroupNotifController;
use App\Http\Controllers\Api\Ynov\IpRestrictionController;
use App\Http\Controllers\Api\Ynov\JourFerieController;
use App\Http\Controllers\Api\Ynov\LoginAttemptController;
use App\Http\Controllers\Api\Ynov\MotifTraitementController;
use App\Http\Controllers\Api\Ynov\NotificationController;
use App\Http\Controllers\Api\Ynov\OtpController;
use App\Http\Controllers\Api\Ynov\Param\ProfessionController;
use App\Http\Controllers\Api\Ynov\Param\BrancheController;
use App\Http\Controllers\Api\Ynov\Param\PaysController;
use App\Http\Controllers\Api\Ynov\Param\VilleController;
use App\Http\Controllers\Api\Ynov\PartnerController;
use App\Http\Controllers\Api\Ynov\PasswordController;
use App\Http\Controllers\Api\Ynov\PaymentController;
use App\Http\Controllers\Api\Ynov\PermissionController;
use App\Http\Controllers\Api\Ynov\PermissionGroupController;
use App\Http\Controllers\Api\Ynov\Prestation\PrestationController;
use App\Http\Controllers\Api\Ynov\Prestation\PrestationDashboardController;
use App\Http\Controllers\Api\Ynov\Prestation\PrestationRoutingController;
use App\Http\Controllers\Api\Ynov\Prestation\PrestationTraitementController;
use App\Http\Controllers\Api\Ynov\Public\ProposititionController as PartnerProposititionController;
use App\Http\Controllers\Api\Ynov\ProduitController;
use App\Http\Controllers\Api\Ynov\ProfileController;
use App\Http\Controllers\Api\Ynov\Rdv\BordereauController;
use App\Http\Controllers\Api\Ynov\Rdv\BordereauDashboardController;
use App\Http\Controllers\Api\Ynov\Rdv\CalendrierController;
use App\Http\Controllers\Api\Ynov\Rdv\DashboardController;
use App\Http\Controllers\Api\Ynov\Rdv\RdvController;
use App\Http\Controllers\Api\Ynov\Rdv\RoutingController;
use App\Http\Controllers\Api\Ynov\Rdv\TraitementController;
use App\Http\Controllers\Api\Ynov\ReseauController;
use App\Http\Controllers\Api\Ynov\RoleController;
use App\Http\Controllers\Api\Ynov\SecurityQuestionController;
use App\Http\Controllers\Api\Ynov\SessionController;
use App\Http\Controllers\Api\Ynov\SignatureController;
use App\Http\Controllers\Api\Ynov\Simulateur\DoihooSimulatorController;
use App\Http\Controllers\Api\Ynov\Simulateur\LprevoSimulatorController;
use App\Http\Controllers\Api\Ynov\Simulateur\YapiSimulatorController;
use App\Http\Controllers\Api\Ynov\Simulateur\YakoEterniteSimulatorController;
use App\Http\Controllers\Api\Ynov\TwoFactorController;
use App\Http\Controllers\Api\Ynov\TypeProduitController;
use App\Http\Controllers\Api\Ynov\UserController;
use App\Http\Controllers\Api\Ynov\WelcomeController;
use App\Services\Api\Ynov\SignatureService;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

/*
|--------------------------------------------------------------------------
| Routes Publiques (sans auth)
|--------------------------------------------------------------------------
*/



Route::prefix('esousciption')->group(function () {
    Route::get('index', WelcomeController::class);
});

// Hook de post-déploiement CI/CD (token Bearer requis)
Route::post('deploy/hook', [DeployHookController::class, 'hook'])
    ->middleware('throttle:10,1');

Route::prefix('v1')->group(function () {

    Route::get('/webdav/read', [DocumentController::class, 'read']);
    Route::put('/webdav/upload', [DocumentController::class, 'upload']);

   

    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('check/user-by-partner', [ParamController::class, 'checkUserByPartner']);
    Route::post('auth/get-register-data', [AuthController::class, 'getRegisterData'])->middleware('throttle:6,1');
    Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:6,1');
    Route::post('auth/register-customer', [AuthController::class, 'registerCustomerAPI'])->middleware('throttle:6,1');

    Route::post('auth/forgot-password', [PasswordController::class, 'forgot'])->middleware('throttle:login');
    Route::post('auth/reset-password', [PasswordController::class, 'reset']);
    Route::post('auth/verify-email', [EmailVerificationController::class, 'verify']);
    Route::post('auth/resend-verification', [EmailVerificationController::class, 'send']);

    Route::post('auth/otp/send', [OtpController::class, 'sendOtp'])
        ->middleware('throttle:5,10');

    Route::post('auth/otp/verify', [OtpController::class, 'verifyOtp'])
        ->middleware('throttle:5,10');

    Route::post('auth/otp/resend', [OtpController::class, 'resendOtp'])
        ->middleware('throttle:5,10');

    Route::post('auth/otp/verify-code', [OtpController::class, 'verifyOtp'])
        ->middleware('throttle:5,10');


    // Routes 2FA/OTP avec token temporaire (auth:sanctum mais pas de check status)
    Route::post('auth/2fa/verify-login', [TwoFactorController::class, 'verifyLogin'])
        ->middleware(['auth:sanctum', 'throttle:5,10']);  // 5 tentatives en 10 minutes
    Route::post('auth/2fa/verify-recovery', [TwoFactorController::class, 'verifyRecovery'])
        ->middleware('throttle:5,30');

    // Route::post('auth/otp/verify-login', [TwoFactorController::class, 'verifyOtp'])
    //     ->middleware('auth:sanctum', 'throttle:5,10');



    Route::prefix('security')->group(function () {
        Route::get('questions/suggested', [SecurityQuestionController::class, 'suggestedQuestions']);
        Route::post('verify-answer', [SecurityQuestionController::class, 'verifyAnswer'])->middleware('throttle:5,15');
        Route::get('questions', [SecurityQuestionController::class, 'getAvailableQuestions']);
        Route::post('verify-email', [SecurityQuestionController::class, 'verifyEmail'])->middleware('throttle:5,15');
    });


    Route::get('auth/freeze-check/{login}', [AuthController::class, 'freezeCheck'])
        ->middleware('throttle:30,1');


    // ============================================================
    // FAQ - Publiques
    // ============================================================
    Route::prefix('faq')->group(function () {
        // Liste des FAQs avec filtres
        Route::get('/', [FaqController::class, 'index']);
        
        // Rechercher dans les FAQs
        Route::get('search', [FaqController::class, 'search']);
        
        // Catégories de FAQs
        Route::get('categories', [FaqCategoryController::class, 'index']);
        
        // Détails d'une FAQ (incrémente les vues)
        Route::get('{uuid_faq}', [FaqController::class, 'show']);
    });

    Route::prefix('paiements')->group(function () {
        // Widget JS
        Route::get('jeko-payment-widget.js', [PaymentController::class, 'jekoPaymentWidget']);

        // Vérification du contrat
        Route::post('contrat/verifier', [PaymentController::class, 'verifierContrat']);

        // Initialisation du paiement (unifié Wave + Jeko)
        Route::post('init', [PaymentController::class, 'initierPaiement']);

        // Vérification du statut d'un paiement (unifié Wave + Jeko)
        Route::get('statut/{referenceInterne}', [PaymentController::class, 'verifierStatut']);

        // Webhook Jeko
        Route::post('jeko/webhook', [PaymentController::class, 'webhookJeko']);

        // Webhook Wave
        Route::post('wave/webhook', [PaymentController::class, 'webhookWave']);
    });

    // ============================================================
    // SIGNATURE ÉLECTRONIQUE
    // ============================================================
    Route::prefix('signature')->group(function () {

        Route::get('signature-widget.js', [SignatureController::class, 'widget']);

        // --- Réservé à l'application hôte ---
        Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
            Route::post('generate-link', [SignatureController::class, 'generateLink']);
        });

         // --- Envoi du lien : authentifié (SMS/WhatsApp payants) ---
        Route::middleware(['auth:sanctum', 'throttle:20,1'])->prefix('send')->group(function () {
            Route::post('email',    [SignatureController::class, 'sendByEmail']);
            Route::post('sms',      [SignatureController::class, 'sendBySms']);
            Route::post('whatsapp', [SignatureController::class, 'sendByWhatsapp']);
        });

        // --- Appelé par le widget ---
        Route::post('webhook', [SignatureController::class, 'receiveSignature'])
            ->middleware('throttle:20,1');

        // --- Passerelle OTP signature (nouveau) ---
        // Réutilise OtpService::verify, renvoie des données autoritaires.
        Route::post('otp/verify', [SignatureController::class, 'verifySignatureOtp'])
            ->middleware('throttle:10,1');

        // --- Polling ---
        Route::get('token/{token}/status', [SignatureController::class, 'checkTokenStatus'])
            ->where('token', SignatureService::TOKEN_PATTERN)
            ->middleware('throttle:240,1');
    });

    Route::prefix('/rdvs/auto')->group(function () {
        // Assignation automatique des RDV (appelé par front-end 3 min après création)
        Route::post('assign', [RoutingController::class, 'autoAssign']);

        // Gestion des RDV expirés (appelé par front-end tous les jours)
        Route::post('expires', [RoutingController::class, 'gererExpires']);
    });

    Route::prefix('/prestations/auto')->group(function () {
        // Assignation automatique des prestations (appelé par front-end quelques minutes après création)
        Route::post('assign', [PrestationRoutingController::class, 'autoAssign']);
    });

});

/*
|--------------------------------------------------------------------------
| Routes Protégées (auth + vérifications)
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->middleware([
    'auth:sanctum',
    'check.account.status',
    'ip.restriction',
    'update.last.activity',
])->group(function () {

    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('auth/logout-all', [AuthController::class, 'logoutAll']);
    Route::post('auth/refresh', [AuthController::class, 'refresh']);
    Route::post('auth/change-password', [PasswordController::class, 'change'])
        ->middleware('permission:auth.change_password');

    // first-login avec ability:password-change
    // Le token temporaire a l'ability 'password-change', pas '*'
    Route::post('auth/first-login', [PasswordController::class, 'firstLogin'])
        ->middleware('ability:password-change');

    Route::group(['middleware' => 'permission:auth.2fa'], function () {
        // Activation 2FA
        Route::get('auth/2fa/qrcode', [TwoFactorController::class, 'enable']);
        Route::post('auth/2fa/confirm', [TwoFactorController::class, 'confirm']);
        Route::post('auth/2fa/disable', [TwoFactorController::class, 'disable']);

        // Gestion 2FA
        Route::get('auth/2fa/status', [TwoFactorController::class, 'status']);
        Route::get('auth/2fa/methods', [TwoFactorController::class, 'methods']);
        Route::post('auth/2fa/recovery-codes', [TwoFactorController::class, 'recoveryCodes']);
    });

    // Route::post('auth/otp/verify', [TwoFactorController::class, 'verifyOtp'])
    //     ->middleware(['throttle:5,10', 'permission:auth.2fa']);

    Route::group(['middleware' => 'permission:auth.devices'], function () {
        Route::get('auth/devices', [DeviceController::class, 'index']);
        Route::post('auth/devices/{uuidDevice}/trust', [DeviceController::class, 'trust']);
        Route::delete('auth/devices/{uuidDevice}', [DeviceController::class, 'revoke']);
    });

    Route::group(['middleware' => 'permission:auth.sessions'], function () {
        Route::get('auth/sessions', [SessionController::class, 'index']);
        Route::delete('auth/sessions/{tokenId}', [SessionController::class, 'revoke']);
    });

    Route::group(['middleware' => 'permission:auth.login_attempts'], function () {
        Route::get('auth/login-attempts', [LoginAttemptController::class, 'index']);
    });

    Route::get('profile', [ProfileController::class, 'show']);
    Route::put('profile', [ProfileController::class, 'update']);
    Route::post('profile/photo', [ProfileController::class, 'updatePhoto']);
    Route::delete('profile/photo', [ProfileController::class, 'deletePhoto']);

    Route::group(['middleware' => 'permission:users.afficher'], function () {
        Route::get('users', [UserController::class, 'index']);
        Route::get('users/{uuid_user}', [UserController::class, 'show']);
    });
        
    Route::prefix('users/{uuid}')->group(function () {
        Route::post('freeze', [FreezeController::class, 'freeze'])->middleware('permission:users.geler');
        Route::group(['middleware' => 'permission:users.degeler'], function () {
            Route::post('unfreeze', [FreezeController::class, 'unfreeze']);
            Route::get('freeze-status', [FreezeController::class, 'status']);
        });
    });
                
    
    
    Route::post('users', [UserController::class, 'store'])->middleware('permission:users.creer');
    Route::put('users/{uuid_user}', [UserController::class, 'update'])->middleware('permission:users.modifier');
    Route::get('users/by-contrat/{id_contrat}', [UserController::class, 'getClientByContratId']);
    Route::post('users/by-role', [UserController::class, 'getUserByCodeRole']);

    // Gestion des agences pour un utilisateur
    // Route::group(['prefix' => 'users/{uuid_user}/agences', 'middleware' => 'permission:agences.assigner_utilisateurs'], function () {
    Route::prefix('users/{uuid_user}/agences')->group(function () {
        Route::group(['middleware' => 'permission:agences.assigner_utilisateurs'], function () {
            Route::get('/', [UserController::class, 'getAgences']);
            Route::post('/', [UserController::class, 'assignAgences']);
            Route::put('/', [UserController::class, 'syncAgences']);
            Route::patch('/primary', [UserController::class, 'setPrimaryAgence']);
            Route::delete('/{uuid_agence}', [UserController::class, 'removeAgence']);
        });
    });

    Route::delete('users/{uuid_user}', [UserController::class, 'destroy'])->middleware('permission:users.supprimer');
    Route::post('users/{uuid_user}/restore', [UserController::class, 'restore'])->middleware('permission:users.restaurer');
    Route::post('users/{uuid_user}/reset-password', [UserController::class, 'resetPassword'])->middleware('permission:users.modifier');

    Route::group(['middleware' => 'permission:users.bloquer'], function () {
        Route::post('users/{uuid_user}/block', [UserController::class, 'block']);
        Route::post('users/{uuid_user}/unblock', [UserController::class, 'unblock']);
    });

    Route::group(['middleware' => 'permission:roles.afficher'], function () {
        Route::get('roles', [RoleController::class, 'index']);
        Route::get('roles/{uuid_role}', [RoleController::class, 'show']);
        Route::get('roles/{uuid_role}/users', [RoleController::class, 'users']);
    });

    Route::post('roles', [RoleController::class, 'store'])->middleware('permission:roles.creer');
    Route::put('roles/{uuid_role}', [RoleController::class, 'update'])->middleware('permission:roles.modifier');
    Route::delete('roles/{uuid_role}', [RoleController::class, 'destroy'])->middleware('permission:roles.supprimer');
    Route::post('roles/{uuid_role}/permissions', [RoleController::class, 'assignPermissions'])->middleware('permission:roles.gerer_permissions');

    Route::get('permissions/suggested-actions', [PermissionController::class, 'suggestedActions'])->middleware('permission:permissions.afficher');

    Route::group(['middleware' => 'permission:permission_groups.afficher'], function () {
        Route::get('permission-groups', [PermissionGroupController::class, 'index']);
        Route::get('permission-groups/{uuid_permissionGroup}', [PermissionGroupController::class, 'show']);
    });

    Route::post('permission-groups', [PermissionGroupController::class, 'store'])->middleware('permission:permission_groups.creer');
    Route::put('permission-groups/{uuid_permissionGroup}', [PermissionGroupController::class, 'update'])->middleware('permission:permission_groups.modifier');
    Route::delete('permission-groups/{uuid_permissionGroup}', [PermissionGroupController::class, 'destroy'])->middleware('permission:permission_groups.supprimer');

    Route::group(['middleware' => 'permission:permissions.afficher'], function () {
        Route::get('permissions', [PermissionController::class, 'index']);
        Route::get('permissions/{uuid_permission}', [PermissionController::class, 'show']);
    });

    Route::prefix('motif-traitements')->group(function () {
        Route::get('/', [MotifTraitementController::class, 'index'])
            ->middleware('permission:motif_traitements.afficher');

        Route::get('actives', [MotifTraitementController::class, 'actives'])
            ->middleware('permission:motif_traitements.afficher');

        Route::get('types/suggested', [MotifTraitementController::class, 'suggestedTypes'])
            ->middleware('permission:motif_traitements.afficher');

        Route::get('{uuid}', [MotifTraitementController::class, 'show'])
            ->middleware('permission:motif_traitements.afficher');

        Route::post('/', [MotifTraitementController::class, 'store'])
            ->middleware('permission:motif_traitements.creer');

        Route::put('{uuid}', [MotifTraitementController::class, 'update'])
            ->middleware('permission:motif_traitements.modifier');

        Route::patch('{uuid}/toggle', [MotifTraitementController::class, 'toggle'])
            ->middleware('permission:motif_traitements.modifier');

        Route::delete('{uuid}', [MotifTraitementController::class, 'destroy'])
            ->middleware('permission:motif_traitements.supprimer');
    });

    Route::prefix('documents-requis')->group(function () {
        Route::get('/', [DocumentRequisController::class, 'index']);

        Route::get('actives', [DocumentRequisController::class, 'actives']);

        Route::get('{uuid}', [DocumentRequisController::class, 'show']);

        Route::post('/', [DocumentRequisController::class, 'store']);

        Route::put('{uuid}', [DocumentRequisController::class, 'update']);

        Route::patch('{uuid}/toggle', [DocumentRequisController::class, 'toggle']);

        Route::delete('{uuid}', [DocumentRequisController::class, 'destroy']);
    });

    Route::post('permissions', [PermissionController::class, 'store'])->middleware('permission:permissions.creer');
    Route::put('permissions/{uuid_permission}', [PermissionController::class, 'update'])->middleware('permission:permissions.modifier');
    Route::delete('permissions/{uuid_permission}', [PermissionController::class, 'destroy'])->middleware('permission:permissions.supprimer');

    Route::group(['middleware' => 'permission:ip_restrictions.afficher'], function () {
        Route::get('ip-restrictions', [IpRestrictionController::class, 'index']);
    });

    Route::post('ip-restrictions', [IpRestrictionController::class, 'store'])->middleware('permission:ip_restrictions.creer');
    Route::delete('ip-restrictions/{uuid_restriction}', [IpRestrictionController::class, 'destroy'])->middleware('permission:ip_restrictions.supprimer');

    Route::group(['middleware' => 'permission.any:users.afficher,users.creer,users.modifier'], function () {
        Route::get('users/search', [UserController::class, 'search']);
        Route::get('users/export', [UserController::class, 'export']);
    });

    Route::group(['middleware' => 'permission.all:users.creer,users.modifier,users.afficher'], function () {
        Route::post('users/bulk', [UserController::class, 'bulkCreate']);
        Route::put('users/bulk', [UserController::class, 'bulkUpdate']);
    });

    //================================================================
    // Routes de questions de sécurité (authentifiées)
    // ================================================================
    Route::prefix('security')->group(function () {
        // Route::get('questions', [SecurityQuestionController::class, 'getAvailableQuestions']);
        Route::get('user-questions', [SecurityQuestionController::class, 'getUserQuestions']);
        Route::post('user-questions', [SecurityQuestionController::class, 'setUserQuestions']);
    });

    // ================================================================
    // Routes admin des questions de sécurité
    // ================================================================
    Route::prefix('admin/security')->middleware('permission:security_questions.gerer')->group(function () {
        Route::get('questions', [SecurityQuestionController::class, 'index']);
        Route::get('questions/{uuid}', [SecurityQuestionController::class, 'show']);
        Route::post('questions', [SecurityQuestionController::class, 'createQuestion']);
        Route::put('questions/{uuid}', [SecurityQuestionController::class, 'updateQuestion']);
        Route::delete('questions/{uuid}', [SecurityQuestionController::class, 'deleteQuestion']);
    });


    Route::prefix('audit')->group(function () {
        // Mes logs personnels
        Route::get('my-activity', [AuditLogController::class, 'getMyActivityLogs']);
        Route::get('my-activity/stats', [AuditLogController::class, 'getMyActivityStats']);

        // Admin : logs des utilisateurs
        Route::middleware('permission:audit.consulter_les_logs')->group(function () {
            Route::get('filters', [AuditLogController::class, 'getFilterOptions']);
            Route::get('activity', [AuditLogController::class, 'getAllActivityLogs']);
            Route::get('activity/user/{uuid_user}', [AuditLogController::class, 'getUserActivityLogs']);
            Route::get('freeze-logs', [AuditLogController::class, 'getFreezeLogs']);
            Route::get('stats', [AuditLogController::class, 'getActivityStats']);
        });

        Route::get('activity/export', [AuditLogController::class, 'exportActivityLogs']);
            // ->middleware('can:export-audit-logs');
    });

    // ============================================================
    // PARTENAIRES
    // ============================================================
    Route::group(['middleware' => 'permission:partners.afficher'], function () {
        Route::get('partners', [PartnerController::class, 'index']);
        Route::get('partners/{uuid_partner}', [PartnerController::class, 'showPartenaire']);
        Route::get('partners/{uuid_partner}/reseaux', [PartnerController::class, 'reseaux']);
    });

    Route::post('partners', [PartnerController::class, 'store']);
    Route::put('partners/{uuid_partner}', [PartnerController::class, 'update'])->middleware('permission:partners.modifier');
    Route::delete('partners/{uuid_partner}', [PartnerController::class, 'destroy'])->middleware('permission:partners.supprimer');

    // ============================================================
    // RESEAUX
    // ============================================================
    Route::group(['middleware' => 'permission:reseaux.afficher'], function () {
        Route::get('reseaux', [ReseauController::class, 'index']);
        Route::get('reseaux/{uuid_reseau}', [ReseauController::class, 'show']);
        Route::get('reseaux/{uuid_reseau}/agences', [ReseauController::class, 'agences']);
    });

    Route::post('reseaux', [ReseauController::class, 'store'])->middleware('permission:reseaux.creer');
    Route::put('reseaux/{uuid_reseau}', [ReseauController::class, 'update'])->middleware('permission:reseaux.modifier');
    Route::delete('reseaux/{uuid_reseau}', [ReseauController::class, 'destroy'])->middleware('permission:reseaux.supprimer');

    // ============================================================
    // AGENCES
    // ============================================================
    Route::group(['middleware' => 'permission:agences.afficher'], function () {
        Route::get('agences', [AgenceController::class, 'index']);
        Route::get('agences/{uuid_agence}', [AgenceController::class, 'show']);
        // nearby : Récupérer les agences proches (géolocalisation)
        Route::get('agences/nearby', [AgenceController::class, 'nearby']);
        Route::get('agences/{uuid_agence}/horaires', [AgenceController::class, 'horaires']);
    });

    Route::post('agences', [AgenceController::class, 'store'])->middleware('permission:agences.creer');
    Route::put('agences/{uuid_agence}', [AgenceController::class, 'update'])->middleware('permission:agences.modifier');
    Route::delete('agences/{uuid_agence}', [AgenceController::class, 'destroy'])->middleware('permission:agences.supprimer');

    Route::group(['middleware' => 'permission:agences.assigner_utilisateurs'], function () {
        Route::post('agences/{uuid_agence}/users', [AgenceController::class, 'assignUsers']);
        Route::delete('agences/{uuid_agence}/users/{uuid_user}', [AgenceController::class, 'removeUser']);

    });


    // ============================================================
    // FAQ - Admin
    // ============================================================
    Route::prefix('admin/faq')->group(function () {
        
        // ============================================================
        // Gestion des FAQs
        // ============================================================
        Route::post('/', [FaqController::class, 'store'])
            ->middleware('permission:faqs.creer');
        
        Route::put('{uuid_faq}', [FaqController::class, 'update'])
            ->middleware('permission:faqs.modifier');
        
        Route::delete('{uuid_faq}', [FaqController::class, 'destroy'])
            ->middleware('permission:faqs.supprimer');
        
        Route::post('{uuid_faq}/toggle', [FaqController::class, 'toggle'])
            ->middleware('permission:faqs.modifier');
        
        // ============================================================
        // Gestion des Catégories
        // ============================================================
        // Liste complète des catégories (admin)
        Route::get('categories', [FaqCategoryController::class, 'index'])
            ->middleware('permission:faq_categories.afficher');
        
        // Catégories pour select (dropdown)
        Route::get('categories/select', [FaqCategoryController::class, 'forSelect'])
            ->middleware('permission:faq_categories.afficher');
        
        // Statistiques des catégories
        Route::get('categories/stats', [FaqCategoryController::class, 'stats'])
            ->middleware('permission:faq_categories.afficher');
        
        // Détails d'une catégorie
        Route::get('categories/{uuid_faq_category}', [FaqCategoryController::class, 'show'])
            ->middleware('permission:faq_categories.afficher');
        
        // Créer une catégorie
        Route::post('categories', [FaqCategoryController::class, 'store'])
            ->middleware('permission:faq_categories.creer');
        
        // Mettre à jour une catégorie
        Route::put('categories/{uuid_faq_category}', [FaqCategoryController::class, 'update'])
            ->middleware('permission:faq_categories.modifier');
        
        // Supprimer une catégorie
        Route::delete('categories/{uuid_faq_category}', [FaqCategoryController::class, 'destroy'])
            ->middleware('permission:faq_categories.supprimer');
        
        // Activer/Désactiver une catégorie
        Route::post('categories/{uuid_faq_category}/toggle', [FaqCategoryController::class, 'toggle'])
            ->middleware('permission:faq_categories.modifier');
        
        // Réordonner les catégories
        Route::post('categories/reorder', [FaqCategoryController::class, 'reorder'])
            ->middleware('permission:faq_categories.modifier');
        
        // Dupliquer une catégorie
        Route::post('categories/{uuid_faq_category}/duplicate', [FaqCategoryController::class, 'duplicate'])
            ->middleware('permission:faq_categories.creer');
    });


    // ============================================================
    // GROUPES DE NOTIFICATION
    // ============================================================
    Route::prefix('group-notifs')->group(function () {
        // Mes groupes (utilisateur connecté)
        Route::get('my-groups', [GroupNotifController::class, 'myGroups']);
        
        // Canaux disponibles
        Route::get('channels', [GroupNotifController::class, 'channels']);
        
        // Définir mon groupe principal
        Route::post('{uuid_group_notif}/set-primary', [GroupNotifController::class, 'setPrimaryGroup']);
    });

    // ============================================================
    // ADMIN - GROUPES DE NOTIFICATION
    // ============================================================
    Route::prefix('admin/group-notifs') ->group(function () {
        // Liste et détails
        Route::get('/', [GroupNotifController::class, 'index'])
            ->middleware('permission:group_notifs.afficher');

        Route::get('stats', [GroupNotifController::class, 'stats'])
            ->middleware('permission:group_notifs.afficher');

        Route::get('{uuid_group_notif}', [GroupNotifController::class, 'show'])
            ->middleware('permission:group_notifs.afficher');

        // CRUD
        Route::post('/', [GroupNotifController::class, 'store'])
            ->middleware('permission:group_notifs.creer');

        Route::put('{uuid_group_notif}', [GroupNotifController::class, 'update'])
            ->middleware('permission:group_notifs.modifier');

        Route::delete('{uuid_group_notif}', [GroupNotifController::class, 'destroy'])
            ->middleware('permission:group_notifs.supprimer');

        // Duplication
        Route::post('{uuid_group_notif}/duplicate', [GroupNotifController::class, 'duplicate'])
            ->middleware('permission:group_notifs.creer');

        // Gestion des utilisateurs
        Route::post('{uuid_group_notif}/users', [GroupNotifController::class, 'assignUsers'])
            ->middleware('permission:group_notifs.assigner');

        Route::delete('{uuid_group_notif}/users/{uuid_user}', [GroupNotifController::class, 'removeUser'])
            ->middleware('permission:group_notifs.assigner');

        // Notifications envoyées via ce groupe
        Route::get('{uuid_group_notif}/notifications', [GroupNotifController::class, 'notifications'])
            ->middleware('permission:group_notifs.afficher');

        Route::put('{uuid_group_notif}/notifications/{batch_uuid}', [GroupNotifController::class, 'updateNotification'])
            ->middleware('permission:group_notifs.modifier');

        Route::delete('{uuid_group_notif}/notifications/{batch_uuid}', [GroupNotifController::class, 'deleteNotification'])
            ->middleware('permission:group_notifs.supprimer');
    });
    // ============================================================
    // NOTIFICATIONS
    // ============================================================
    Route::prefix('notifications')->group(function () {
        // Liste des notifications
        Route::get('/', [NotificationController::class, 'index']);
        
        // Nombre de notifications non lues
        Route::get('unread-count', [NotificationController::class, 'unreadCount']);
        
        // Marquer toutes comme lues
        Route::post('mark-all-read', [NotificationController::class, 'markAllAsRead']);
        
        // Actions sur une notification spécifique
        Route::prefix('{uuid_notification}')->group(function () {
            Route::post('read', [NotificationController::class, 'markAsRead']);
            Route::post('important', [NotificationController::class, 'markAsImportant']);
            Route::post('unimportant', [NotificationController::class, 'unmarkImportant']);
            Route::delete('/', [NotificationController::class, 'destroy']);
        });
    });

    // ============================================================
    // ADMIN - NOTIFICATIONS
    // ============================================================
    Route::prefix('admin/notifications')->group(function () {
            Route::post('/', [NotificationController::class, 'create'])
                ->middleware('permission:notifications.creer');
            
            Route::post('group', [NotificationController::class, 'createForGroup'])
                ->middleware('permission:notifications.creer');
    });


    // ============================================================
    // TYPES DE PRODUITS
    // ============================================================
    Route::prefix('type-produits')->group(function () {
        Route::get('/', [TypeProduitController::class, 'index'])
            ->middleware('permission:produits.afficher');
        
        Route::get('select', [TypeProduitController::class, 'select'])
            ->middleware('permission:produits.afficher');
        
        Route::get('{uuid_type_produit}', [TypeProduitController::class, 'show'])
            ->middleware('permission:produits.afficher');
        
        Route::post('/', [TypeProduitController::class, 'store'])
            ->middleware('permission:produits.creer');
        
        Route::put('{uuid_type_produit}', [TypeProduitController::class, 'update'])
            ->middleware('permission:produits.modifier');
        
        Route::delete('{uuid_type_produit}', [TypeProduitController::class, 'destroy'])
            ->middleware('permission:produits.supprimer');
    });

    // ============================================================
    // PRODUITS
    // ============================================================
    Route::prefix('produits')->group(function () {
        // Liste et détails
        Route::get('/', [ProduitController::class, 'index'])
            ->middleware('permission:produits.afficher');
        
        Route::get('stats', [ProduitController::class, 'stats'])
            ->middleware('permission:produits.afficher');
        
        Route::get('{uuid_produit}', [ProduitController::class, 'show'])
            ->middleware('permission:produits.afficher');
        
        // CRUD
        Route::post('/', [ProduitController::class, 'store'])
            ->middleware('permission:produits.creer');
        
        Route::put('{uuid_produit}', [ProduitController::class, 'update'])
            ->middleware('permission:produits.modifier');
        
        Route::delete('{uuid_produit}', [ProduitController::class, 'destroy'])
            ->middleware('permission:produits.supprimer');
        
        // Formules
        Route::get('{uuid_produit}/formules', [ProduitController::class, 'getFormules'])
            ->middleware('permission:produits.afficher');
        
        Route::post('{uuid_produit}/formules', [ProduitController::class, 'storeFormule'])
            ->middleware('permission:produits.creer');
        
        Route::put('formules/{uuid_formule}', [ProduitController::class, 'updateFormule'])
            ->middleware('permission:produits.modifier');
        
        Route::delete('formules/{uuid_formule}', [ProduitController::class, 'destroyFormule'])
            ->middleware('permission:produits.supprimer');
        
        // Prestations du produit
        Route::get('{uuid_produit}/prestations', [ProduitController::class, 'getPrestations']);
            // ->middleware('permission:produits.afficher');
        
        // Types de prestations disponibles pour le produit
        Route::get('{uuid_produit}/prestations/available', [ProduitController::class, 'availablePrestations']);
            // ->middleware('permission:produits.afficher');
        
        Route::post('{uuid_produit}/prestations', [ProduitController::class, 'assignPrestation'])
            ->middleware('permission:produits.modifier');
        
        Route::put('prestations/{uuid_association}', [ProduitController::class, 'updatePrestationAssociation'])
            ->middleware('permission:produits.modifier');

        Route::delete('prestations/{uuid_association}', [ProduitController::class, 'removePrestation'])
            ->middleware('permission:produits.modifier');
        
        // Garanties du produit
        Route::get('{uuid_produit}/garanties', [ProduitController::class, 'getGaranties'])
            ->middleware('permission:produits.afficher');
        
        Route::post('{uuid_produit}/garanties', [ProduitController::class, 'storeGarantie'])
            ->middleware('permission:produits.creer');
        
        Route::put('garanties/{uuid_produit_garantie}', [ProduitController::class, 'updateGarantie'])
            ->middleware('permission:produits.modifier');
        
        Route::delete('garanties/{uuid_produit_garantie}', [ProduitController::class, 'destroyGarantie'])
            ->middleware('permission:produits.supprimer');
    });

    // ============================================================
    // PRESTATIONS
    // ============================================================
    Route::prefix('prestations')->group(function () {

        // ============================================================
        // VÉRIFICATIONS ET ÉLIGIBILITÉ
        // ============================================================
        Route::get('motifs', [PrestationController::class, 'motifsWithMaxAmount']);
            // ->middleware('permission:prestations.creer');

        Route::post('check-motif-appointment', [PrestationController::class, 'checkMotifAppointment'])
            ->middleware('permission:prestations.creer');

        Route::post('check-eligibility', [PrestationController::class, 'checkEligibility'])
            ->middleware('permission:prestations.creer');

        // ============================================================
        // DASHBOARD PRESTATIONS
        // ============================================================
        Route::get('dashboard', [PrestationDashboardController::class, 'dashboard'])
            ->middleware('permission:prestations.afficher');

        Route::get('dashboard/stats', [PrestationDashboardController::class, 'stats'])
            ->middleware('permission:prestations.afficher');

        Route::get('dashboard/stats-by-type', [PrestationDashboardController::class, 'statsByType'])
            ->middleware('permission:prestations.afficher');

        Route::get('dashboard/stats-by-gestionnaire', [PrestationDashboardController::class, 'statsByGestionnaire'])
            ->middleware('permission:prestations.afficher');

        Route::get('dashboard/stats-by-partner', [PrestationDashboardController::class, 'statsByPartner'])
            ->middleware('permission:prestations.afficher');

        Route::get('dashboard/file-attente', [PrestationDashboardController::class, 'fileAttente'])
            ->middleware('permission:prestations.afficher');

        Route::get('dashboard/evolution', [PrestationDashboardController::class, 'evolution'])
            ->middleware('permission:prestations.afficher');

        

        // ============================================================
        // CRUD PRESTATIONS
        // ============================================================
        Route::get('', [PrestationController::class, 'index'])
            ->middleware('permission:prestations.afficher');

        Route::post('', [PrestationController::class, 'store'])
            ->middleware('permission:prestations.creer');

        // ============================================================
        // CATÉGORIES DE PRESTATIONS
        // ============================================================
        Route::get('categories', [PrestationController::class, 'categories']);

        Route::post('categories', [PrestationController::class, 'storeCategory'])
            ->middleware('permission:prestations.creer');

        // ============================================================
        // TYPES DE PRESTATIONS
        // ============================================================
        Route::get('types', [PrestationController::class, 'types'])
            ->middleware('permission:prestations.afficher');

        Route::post('types', [PrestationController::class, 'storeType'])
            ->middleware('permission:prestations.creer');


        // ============================================================
        // ASSIGNATION ET ROUTAGE
        // ============================================================
        // Route::prefix('routing')->group(function () {
            Route::post('reassign-multiple', [PrestationRoutingController::class, 'reassignMultiple'])
                ->middleware('permission:prestations.retransmettre');

            Route::post('{uuid_prestation}/reassign', [PrestationRoutingController::class, 'reassign'])
                ->middleware('permission:prestations.retransmettre');

            Route::post('{uuid_prestation}/assign', [PrestationRoutingController::class, 'assignSingle'])
                ->middleware('permission:prestations.modifier');
        // });

        // ============================================================
        // TRAITEMENT
        // ============================================================
        Route::post('{uuid_prestation}/traiter', [PrestationTraitementController::class, 'traiter'])
            ->middleware('permission:prestations.traiter');

        Route::post('{uuid_prestation}/annuler', [PrestationTraitementController::class, 'annuler'])
            ->middleware('permission:prestations.annuler');

        Route::get('{uuid_prestation}/historique', [PrestationTraitementController::class, 'historique'])
            ->middleware('permission:prestations.afficher');

        

        Route::get('{uuid_prestation}', [PrestationController::class, 'show'])
            ->middleware('permission:prestations.afficher');

        Route::put('{uuid_prestation}', [PrestationController::class, 'update'])
            ->middleware('permission:prestations.modifier');

        Route::delete('{uuid_prestation}', [PrestationController::class, 'destroy'])
            ->middleware('permission:prestations.supprimer');

        Route::get('categories/{uuid_category}', [PrestationController::class, 'showCategory'])
            ->middleware('permission:prestations.afficher');

        Route::put('categories/{uuid_category}', [PrestationController::class, 'updateCategory'])
            ->middleware('permission:prestations.modifier');

        Route::delete('categories/{uuid_category}', [PrestationController::class, 'deleteCategory'])
            ->middleware('permission:prestations.supprimer');

        
        Route::get('types/{uuid_type}', [PrestationController::class, 'showType'])
            ->middleware('permission:prestations.afficher');

        Route::put('types/{uuid_type}', [PrestationController::class, 'updateType'])
            ->middleware('permission:prestations.modifier');

        Route::delete('types/{uuid_type}', [PrestationController::class, 'deleteType'])
            ->middleware('permission:prestations.supprimer');
        // ============================================================
        // STATISTIQUES
        // ============================================================
        Route::get('stats-prestations', [PrestationController::class, 'prestationStats'])
            ->middleware('permission:prestations.afficher');

        Route::get('stats', [PrestationController::class, 'stats'])
            ->middleware('permission:prestations.afficher');
    });

    // ============================================================
    // RENDEZ-VOUS (RDV) - CLIENT
    // ============================================================
    Route::prefix('bordereaux')->group(function () {
        // Dashboard bordereau (API-only)
        Route::get('dashboard', [BordereauDashboardController::class, 'dashboard'])
            ->middleware('permission:rdvs.afficher');

        Route::get('dashboard/stats', [BordereauDashboardController::class, 'stats'])
            ->middleware('permission:rdvs.afficher');

        Route::get('dashboard/lots', [BordereauDashboardController::class, 'index'])
            ->middleware('permission:rdvs.afficher');

        Route::get('lots', [BordereauController::class, 'indexLots'])
            ->middleware('permission:rdvs.afficher');

        Route::get('details', [BordereauController::class, 'indexDetails'])
            ->middleware('permission:rdvs.afficher');

        Route::post('details/import', [BordereauController::class, 'importDetails'])
                ->middleware('permission:rdvs.import_bordereau_final');

        // Transmettre des RDV par email avec fichier Excel
        Route::post('transmettre-email-gest-prestation', [BordereauController::class, 'transmettreParEmail'])
            ->middleware('permission:rdvs.transmettre_bordereau_gest_prestation');

        // Récupérer les gestionnaires prestation
        Route::get('gestionnaires-prestation', [BordereauController::class, 'getGestionnairesPrestation'])
            ->middleware('permission:rdvs.afficher');

        Route::get('dashboard/{uuid_bordereau}', [BordereauDashboardController::class, 'show'])
            ->middleware('permission:rdvs.afficher');

        Route::put('details/{uuid_detail_bordereau_rdv}', [BordereauController::class, 'updateDetail'])
            ->middleware('permission:rdvs.afficher');

        Route::patch('details/{uuid_detail_bordereau_rdv}', [BordereauController::class, 'updateDetail'])
            ->middleware('permission:rdvs.afficher');
    });

    Route::prefix('rdvs')->group(function () {
        // Motifs disponibles
        Route::get('motifs', [RdvController::class, 'motifs']);
            // ->middleware('permission:rdvs.creer');

        // Agences disponibles
        Route::get('agences', [RdvController::class, 'agences'])
            ->middleware('permission:rdvs.afficher');

        // Dates disponibles
        Route::get('dates-disponibles', [RdvController::class, 'datesDisponibles']);
            // ->middleware('permission:rdvs.creer');

        // Vérifier une date
        Route::post('verifier-date', [RdvController::class, 'verifierDate']);
            // ->middleware('permission:rdvs.creer');

        // Liste globale des RDV avec filtres (DOIT ÊTRE AVANT LA ROUTE AVEC PARAMÈTRE)
        Route::get('list', [RdvController::class, 'getList'])->middleware('permission:rdvs.afficher');

        // Liste globale des RDV avec filtres (gestionnaire auto-appliqué si besoin)
        Route::get('clients-arrives', [RdvController::class, 'clientsArrives'])->middleware('permission:rdvs.afficher');

        // Mes rendez-vous CLIENT (connecté)
        Route::get('/', [RdvController::class, 'index']);
        Route::get('stats', [RdvController::class, 'stats']);

        // Calendrier des RDV Gestionnaire (connecté) ou Admin (tous les RDV)
        Route::get('calendrier', [CalendrierController::class, 'calendrier'])
            ->middleware('permission:rdvs.calendrier');
        Route::get('calendrier/stats', [CalendrierController::class, 'stats'])
            ->middleware('permission:rdvs.calendrier');

        // Détails d'un rendez-vous connecté (admin ou gestionnaire)
        Route::get('{uuid_rdvs}/detail-rdv', [RdvController::class, 'showDetailAdmin'])
            ->middleware('permission:rdvs.afficher');

        // Détails d'un rendez-vous connecté (client)
        Route::get('{uuid_rdvs}', [RdvController::class, 'show']);

        // Créer un rendez-vous
        Route::post('/', [RdvController::class, 'store'])
            ->middleware('permission:rdvs.creer');

        // Signaler sa présence
        Route::post('{uuid_rdvs}/signaler-presence', [RdvController::class, 'signalerPresence']);

        // Annuler un rendez-vous
        Route::post('{uuid_rdvs}/cancel', [RdvController::class, 'cancel'])->middleware('permission:rdvs.annuler');

        // Liste des rendez-vous d'une agence
        Route::get('agence/{uuid_agence}', [RdvController::class, 'agenceRdvs']);
    });

    // ============================================================
    // RENDEZ-VOUS (RDV) - TRAITEMENT
    // ============================================================
    Route::prefix('rdvs/traitement')->group(function () {
        // Transmettre/Assigner un RDV à un gestionnaire (passe automatiquement en transmis)
        // Route::post('{uuid_rdvs}/transmettre', [TraitementController::class, 'assignGestionnaire']);
        
        Route::get('get-motifs-traitement/', [MotifTraitementController::class, 'index']);

        
        // Rééquilibrer la charge des gestionnaires
        Route::post('reequilibrer', [RoutingController::class, 'reequilibrer']);

        // Réassigner plusieurs RDV manuellement avec notification groupée
        Route::post('reassigner-multiple', [RoutingController::class, 'reassignerMultiple'])->middleware('permission:rdvs.retransmettre');

        
        // Réassigner un RDV manuellement
        Route::post('{uuid_rdvs}/reassigner', [RoutingController::class, 'reassigner'])->middleware('permission:rdvs.retransmettre');
        
        // Recuperer les produits de tranformation pour un RDV
        Route::get('{uuid_rdvs}/produits-transformation', [RdvController::class, 'getProduitsTransformation']);

        // Traiter un RDV (effectuer le traitement)
        Route::post('{uuid_rdvs}/traiter', [TraitementController::class, 'traiter'])->middleware('permission:rdvs.traiter');
        
        // Reporter un RDV (client n'est pas venu)
        Route::post('{uuid_rdvs}/reporter', [TraitementController::class, 'reporter'])->middleware('permission:rdvs.reporter');
        
        // Rejeter un RDV
        Route::post('{uuid_rdvs}/rejeter', [TraitementController::class, 'rejeter'])->middleware('permission:rdvs.rejeter');
        
        // Annuler un RDV (admin)
        Route::post('{uuid_rdvs}/annuler', [TraitementController::class, 'annuler'])->middleware('permission:rdvs.annuler');
        
        // Ajouter une observation/commentaire
        Route::post('{uuid_rdvs}/observation', [TraitementController::class, 'addObservation']);
        
        // Historique des traitements d'un RDV
        Route::get('{uuid_rdvs}/historique', [TraitementController::class, 'historique']);
        
        // Marquer comme expiré
        Route::post('{uuid_rdvs}/expirer', [TraitementController::class, 'expirer'])->middleware('permission:rdvs.expirer');

        // Liste des garanties d'un produit (pour le traitement des RDV)
        Route::get('produits/{uuid_produit}/garanties', [ProduitController::class, 'getGaranties']);
    });


    // Tableau de bord
    Route::prefix('dashboard')->group(function () {
        Route::get('/', [DashboardController::class, 'dashboard']);
        Route::get('stats', [DashboardController::class, 'stats']);
        Route::get('stats/motif', [DashboardController::class, 'statsByMotif']);
        Route::get('stats/gestionnaire', [DashboardController::class, 'statsByGestionnaire']);
        Route::get('stats/agence', [DashboardController::class, 'statsByAgence']);
        
        // Dashboard global uniquement (statistiques, file d'attente...)
    });


    // ============================================================
    // JOURS FÉRIÉS
    // ============================================================
    Route::prefix('jour-feries')->group(function () {
        
        // ============================================================
        // ROUTES SPÉCIFIQUES (DOIVENT ÊTRE AVANT LA ROUTE AVEC PARAMÈTRE)
        // ============================================================
        
        // Utilitaires - routes sans paramètre
        Route::get('stats', [JourFerieController::class, 'stats'])
            ->middleware('permission:jour_feries.afficher');
        
        Route::post('verifier', [JourFerieController::class, 'verifier'])
            ->middleware('permission:jour_feries.afficher');
        
        Route::get('prochains-jours-ouvres', [JourFerieController::class, 'prochainsJoursOuvres'])
            ->middleware('permission:jour_feries.afficher');
        
        // Route avec paramètre dans l'URL
        Route::get('annee/{year}', [JourFerieController::class, 'annee'])
            ->middleware('permission:jour_feries.afficher')
            ->where('year', '[0-9]{4}');
        
        // ============================================================
        // ROUTES AVEC PARAMÈTRE UUID (DOIVENT ÊTRE APRÈS LES ROUTES SPÉCIFIQUES)
        // ============================================================
        
        // CRUD - Création (sans paramètre)
        Route::post('/', [JourFerieController::class, 'store'])
            ->middleware('permission:jour_feries.creer');
            
        // Liste (sans paramètre)
        Route::get('/', [JourFerieController::class, 'index'])
            ->middleware('permission:jour_feries.afficher');
        
        // Routes avec UUID - doivent être en dernier
        Route::get('{uuid_jour_ferie}', [JourFerieController::class, 'show'])
            ->middleware('permission:jour_feries.afficher');
        
        Route::put('{uuid_jour_ferie}', [JourFerieController::class, 'update'])
            ->middleware('permission:jour_feries.modifier');
        
        Route::delete('{uuid_jour_ferie}', [JourFerieController::class, 'destroy'])
            ->middleware('permission:jour_feries.supprimer');
    });


    // Route protégée espaces client
    Route::prefix('espaces-client')->group(function () {
        Route::get('dashboard', [CustomerController::class, 'index']);
        Route::get('contrats/', [CustomerController::class, 'getAllContrat']);
        Route::post('add-new-contrats/', [CustomerController::class, 'addNewContrat']);
        Route::get('contrat-details/{contrat_id}', [CustomerController::class, 'getContratDetails']);
        Route::get('contrats-factures/', [CustomerController::class, 'getContratsFactures']);
        Route::get('contrat-etat-cotisation/{contrat_id}', [CustomerController::class, 'getContratEtatCotisation']);
    });

    // ============================================================
    // SIGNATURE ÉLECTRONIQUE - Administration
    // ============================================================
    // Route::prefix('signature')->group(function () {
    //     // Envoyer le lien de signature par Email
    //     Route::post('send-email', [SignatureController::class, 'sendByEmail']);

    //     // Envoyer le lien de signature par SMS
    //     Route::post('send-sms', [SignatureController::class, 'sendBySms']);

    //     // Envoyer le lien de signature par WhatsApp
    //     Route::post('send-whatsapp', [SignatureController::class, 'sendByWhatsapp']);
    // });



    // groupe de route pour les paramètres de configuration

    Route::prefix('param')->group(function () {
        Route::get('branches', [BrancheController::class, 'index']);
        Route::post('branches', [BrancheController::class, 'store']);
        Route::get('branches/{uuid_branche}', [BrancheController::class, 'show']);
        Route::put('branches/{uuid_branche}', [BrancheController::class, 'update']);
        Route::delete('branches/{uuid_branche}', [BrancheController::class, 'destroy']);

        Route::get('get-reseau-product', [ParamController::class, 'getReseauProducts']);
        Route::post('get-product-by-reseau', [ParamController::class, 'getProductByReseau']);
        Route::post('get-product-by-partner', [ParamController::class, 'getProductByPartner']);
        Route::get('get-partner-product', [ParamController::class, 'getPartnerProducts']);
        Route::post('store-product-partner', [ParamController::class, 'storePartnerProduct']);
        Route::put('update-product-partner/{uuid}', [ParamController::class, 'updatePartnerProduct']);
        Route::delete('delete-product-partner/{uuid}', [ParamController::class, 'deletePartnerProduct']);
        Route::post('restore-product-partner/{uuid}', [ParamController::class, 'restorePartnerProduct']);
        Route::post('store-product-reseau', [ParamController::class, 'storeReseauProduct']);
        Route::put('update-product-reseau/{uuid}', [ParamController::class, 'updateReseauProduct']);
        Route::delete('delete-product-reseau/{uuid}', [ParamController::class, 'deleteReseauProduct']);

        

        // gestion des villes 
        Route::get('villes', [VilleController::class, 'indexVilles']);
        Route::post('villes', [VilleController::class, 'storeVille']);
        Route::get('villes/{uuid_ville}', [VilleController::class, 'show']);
        Route::put('villes/{uuid_ville}', [VilleController::class, 'update']);
        Route::delete('villes/{uuid_ville}', [VilleController::class, 'destroy']);

        // gestion des pays
        Route::get('pays', [PaysController::class, 'indexPays']);
        Route::post('pays', [PaysController::class, 'storePays']);
        Route::get('pays/{uuid_pays}', [PaysController::class, 'show']);
        Route::put('pays/{uuid_pays}', [PaysController::class, 'update']);
        Route::delete('pays/{uuid_pays}', [PaysController::class, 'destroy']);
        
        Route::get('get-villes-nsil', [ParamController::class, 'getNsilVilles']);
        Route::get('get-professions-nsil', [ParamController::class, 'getNsilProfession']); 
        Route::get('get-filiations', [ParamController::class, 'getFiliation']); 
        Route::get('get-sigle-banque', [ParamController::class, 'getSigleBanque']);
        Route::post('get-guichet-by-banque', [ParamController::class, 'getGuichetByBanque']);

        // gestion des professions
        Route::get('professions', [ProfessionController::class, 'indexProfession']);
        Route::post('professions', [ProfessionController::class, 'storeProfession']);
        Route::put('professions/{uuid_profession}', [ProfessionController::class, 'updateProfession']);
        Route::delete('professions/{uuid_profession}', [ProfessionController::class, 'destroy']);
    });

    // groupe de route enregistrement du contrat et ces acteurs
    Route::prefix('esouscription')->group(function () {

        // get personne by nni endpoint
        Route::post('get-personne-by-NNI', [CheckController::class, 'getPersonByNni']);
        Route::post('get-personne-by-idclient', [CheckController::class, 'getPersonByIdClient']);

        // crud acteurs
        Route::get('get-acteurs', [ActeurController::class, 'getActeurs']);
        Route::post('store-acteur', [ActeurController::class, 'storeActeur']);
        Route::get('show-acteur/{uuid}', [ActeurController::class, 'showActeur']);
        Route::put('update-acteur/{uuid}', [ActeurController::class, 'updateActeur']);
        Route::delete('delete-acteur/{uuid}', [ActeurController::class, 'deleteActeur']);
        Route::get('restore-acteur/{uuid}', [ActeurController::class, 'restoreActeur']);

        // crud santer
        Route::get('get-sante-data', [SanteController::class, 'getSanteData']);
        Route::post('store-santer', [SanteController::class, 'storeSante']);
        Route::get('show-sante/{uuid}', [SanteController::class, 'showSante']);
        Route::put('update-sante/{uuid}', [SanteController::class, 'updateSante']);
        Route::delete('delete-sante/{uuid}', [SanteController::class, 'destroySante']);
        Route::get('restore-sante/{uuid}', [SanteController::class, 'restoreSante']);
        Route::get('get-trashed-sante', [SanteController::class, 'getTrashedSante']);

        // crud relations contrat-acteur
        Route::get('get-contrats-acteurs', [ContratActeurController::class, 'index']);
        Route::post('store-contrat-acteur', [ContratActeurController::class, 'store']);
        Route::get('show-contrat-acteur/{uuid}', [ContratActeurController::class, 'show']);
        Route::put('update-contrat-acteur/{uuid}', [ContratActeurController::class, 'update']);
        Route::delete('delete-contrat-acteur/{uuid}', [ContratActeurController::class, 'destroy']);
        Route::get('restore-contrat-acteur/{uuid}', [ContratActeurController::class, 'restore']);

        // crud contratsh
        Route::get('dashboard-contrats', [ContratController::class, 'dashboard']);
        Route::get('dashboard-validation', [ValidationController::class, 'dashboard']);
        Route::get('get-contrats', [ContratController::class, 'index']);
        Route::get('get-partners-distinct', [ValidationController::class, 'getPartnerDistinct']);
        Route::get('get-contrats-by-partner/{partner_uuid}', [ValidationController::class, 'getContratsByPartner']);
        Route::post('store-contrat', [ContratController::class, 'store']);
        Route::get('show-contrat/{uuid}', [ContratController::class, 'show']);
        Route::put('update-contrat/{uuid}', [ContratController::class, 'update']);
        Route::post('transmettre-contrat/{uuid}', [ContratController::class, 'transmit']);
        Route::post('accepter-contrat/{uuid}', [ValidationController::class, 'acceptContrat']);
        Route::post('rejeter-contrat/{uuid}', [ValidationController::class, 'rejectContrat']);
        Route::post('annuler-contrat/{uuid}', [ContratController::class, 'cancel']);
        Route::delete('delete-contrat/{uuid}', [ContratController::class, 'destroy']);
        Route::get('restore-contrat/{uuid}', [ContratController::class, 'restore']);

        // CRUD DOCUMENTS
        Route::get('get-documents', [DocumentController::class, 'getDocuments']);
        Route::post('store-document', [DocumentController::class, 'storeDocument']);
        Route::post('upload-doc',[DocumentController::class, 'uploadDoc']);

        Route::post('/upload-multiple', [DocumentController::class, 'uploadMultidoc']);
        Route::get('/preview-doc', [DocumentController::class, 'previewDoc']);
        Route::get('show-document/{uuid}', [DocumentController::class, 'showDocument']);

        Route::put('update-document/{uuid}', [DocumentController::class, 'updateDocument']);
        Route::delete('delete-document/{uuid}', [DocumentController::class, 'destroyDocument']);
        Route::get('restore-document/{uuid}', [DocumentController::class, 'restoreDocument']);
        Route::get('force-delete-document/{uuid}', [DocumentController::class, 'forceDeleteDocument']);
        Route::get('get-trashed-documents', [DocumentController::class, 'getTrashedDocuments']);

        // GESTION STORE CONTRAT
        Route::post('store-propositition', [PropositionController::class, 'storeSouscription']);
        Route::get('get-propositions/{uuid_user}', [PropositionController::class, 'getPropositions']);
        Route::put('update-proposition/{uuid}', [PropositionController::class, 'updateProposition']);
        Route::post('store-contrat', [ContratController::class, 'store']);
        Route::get('show-contrat/{uuid}', [ContratController::class, 'showContrat']);

        // GESTION STORE CONTRAT INACHEVE
        Route::post('store-contrat-draft', [DraftPropoController::class, 'createDraftPropo']);
        Route::post('complete-contrat-draft/{uuid}', [DraftPropoController::class, 'completeDraftPropo']);


        // simulateur de prime 
         Route::post('simulateurs/doihoo', [DoihooSimulatorController::class, 'simulate'])
        ->middleware('throttle:30,1');

        Route::post('simulateurs/lprevo', [LprevoSimulatorController::class, 'simulate'])
            ->middleware('throttle:30,1');

        Route::post('simulateurs/yapi', [YapiSimulatorController::class, 'simulate'])
            ->middleware('throttle:30,1');

        Route::post('simulateurs/yako-eternite', [YakoEterniteSimulatorController::class, 'simulate'])
            ->middleware('throttle:30,1');

    });

    Route::post('partners/souscriptions', [PartnerProposititionController::class, 'storeApiSouscription'])
        ->middleware('throttle:10,1')
        ->name('partners.souscriptions.store');
});
