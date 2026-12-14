<?php

declare(strict_types=1);

namespace App;

use App\Controllers\AcademicYearController;
use App\Controllers\AnalysisController;
use App\Controllers\AuthController;
use App\Controllers\ClassController;
use App\Controllers\DashboardController;
use App\Controllers\ExamController;
use App\Controllers\HealthController;
use App\Controllers\ImportController;
use App\Controllers\NotificationController;
use App\Controllers\OutcomeController;
use App\Controllers\ParentController;
use App\Controllers\PublicResultController;
use App\Controllers\ReportController;
use App\Controllers\ResultController;
use App\Controllers\SchoolController;
use App\Controllers\ShareController;
use App\Controllers\SmsController;
use App\Controllers\StudentController;
use App\Controllers\SubjectController;
use App\Controllers\SystemController;
use App\Controllers\TeacherController;
use App\Controllers\TemplateController;
use App\Controllers\UploadController;
use App\Core\Container;
use App\Core\CredentialCipher;
use App\Core\HttpException;
use App\Core\Logger;
use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;
use App\Core\Router;
use App\Middleware\AuthMiddleware;
use App\Middleware\CorsMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\RateLimitMiddleware;
use App\Middleware\RoleMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Middleware\TenantMiddleware;
use App\Providers\Sms\MockProvider;
use App\Providers\Sms\NetgsmProvider;
use App\Providers\Sms\SmsProviderFactory;
use App\Providers\Sms\SmsProviderInterface;
use App\Repositories\AcademicYearRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\ClassRepository;
use App\Repositories\ExamRepository;
use App\Repositories\FormTemplateRepository;
use App\Repositories\OutcomeRepository;
use App\Repositories\RefreshTokenRepository;
use App\Repositories\SchoolRepository;
use App\Repositories\SchoolSmsSettingRepository;
use App\Repositories\StudentRepository;
use App\Repositories\SubjectRepository;
use App\Repositories\TeacherAssignmentRepository;
use App\Repositories\UserRepository;
use App\Services\AnalysisService;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\CommentEngineService;
use App\Services\ExcelService;
use App\Services\FormGeneratorService;
use App\Services\ImportService;
use App\Services\MailService;
use App\Services\PdfService;
use App\Services\ScoringService;
use App\Services\ShareLinkService;
use App\Services\SmsService;
use Medoo\Medoo;

final class Application
{
    public readonly Container $container;
    public readonly Router $router;
    private readonly array $config;

    public function __construct(?array $configOverride = null)
    {
        $config = $configOverride ?? require dirname(__DIR__) . '/config/app.php';
        $this->config = $config;
        $this->container = new Container();
        $this->router = new Router();

        $this->registerBindings($config);
        $this->registerRoutes($config);
    }

    public function handle(Request $request): Response
    {
        try {
            return $this->router->dispatch($request, $this->container);
        } catch (HttpException $e) {
            return Response::error($e->errorCode, $e->getMessage(), $e->statusCode, $e->details);
        } catch (\Throwable $e) {
            /** @var Logger $logger */
            $logger = $this->container->get(Logger::class);
            $logger->error('Unhandled exception', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            $details = !empty($this->config['debug']) ? [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ] : [];

            return Response::error(
                'INTERNAL_SERVER_ERROR',
                'Beklenmeyen bir sunucu hatasi olustu. Lutfen daha sonra tekrar deneyin.',
                500,
                $details
            );
        }
    }

    private function registerBindings(array $config): void
    {
        $c = $this->container;
        $c->instance('config', $config);
        $c->singleton(RequestContext::class, static fn () => new RequestContext());
        $c->singleton(Logger::class, static fn () => new Logger($config['storage_path'] . '/logs'));

        $c->singleton(Medoo::class, static function () use ($config): Medoo {
            $factory = require dirname(__DIR__) . '/config/database.php';
            return $factory($config['db']);
        });

        // Repositories
        $c->singleton(UserRepository::class, static fn (Container $di) => new UserRepository($di->get(Medoo::class), $di->get(RequestContext::class)));
        $c->singleton(SchoolRepository::class, static fn (Container $di) => new SchoolRepository($di->get(Medoo::class), $di->get(RequestContext::class)));
        $c->singleton(CredentialCipher::class, static fn (Container $di) => new CredentialCipher((string) ($di->get('config')['jwt']['secret'] ?? 'optikanaliz-default-key')));
        $c->singleton(SchoolSmsSettingRepository::class, static fn (Container $di) => new SchoolSmsSettingRepository(
            $di->get(Medoo::class),
            $di->get(RequestContext::class),
            $di->get(CredentialCipher::class)
        ));
        $c->singleton(SmsProviderFactory::class, static fn (Container $di) => new SmsProviderFactory(
            $di->get(SchoolSmsSettingRepository::class)
        ));
        $c->singleton(RefreshTokenRepository::class, static fn (Container $di) => new RefreshTokenRepository($di->get(Medoo::class), $di->get(RequestContext::class)));
        $c->singleton(AuditLogRepository::class, static fn (Container $di) => new AuditLogRepository($di->get(Medoo::class), $di->get(RequestContext::class)));
        $c->singleton(StudentRepository::class, static fn (Container $di) => new StudentRepository($di->get(Medoo::class), $di->get(RequestContext::class)));
        $c->singleton(AcademicYearRepository::class, static fn (Container $di) => new AcademicYearRepository($di->get(Medoo::class), $di->get(RequestContext::class)));
        $c->singleton(ClassRepository::class, static fn (Container $di) => new ClassRepository($di->get(Medoo::class), $di->get(RequestContext::class)));
        $c->singleton(SubjectRepository::class, static fn (Container $di) => new SubjectRepository($di->get(Medoo::class), $di->get(RequestContext::class)));
        $c->singleton(OutcomeRepository::class, static fn (Container $di) => new OutcomeRepository($di->get(Medoo::class), $di->get(RequestContext::class)));
        $c->singleton(TeacherAssignmentRepository::class, static fn (Container $di) => new TeacherAssignmentRepository($di->get(Medoo::class), $di->get(RequestContext::class)));
        $c->singleton(FormTemplateRepository::class, static fn (Container $di) => new FormTemplateRepository($di->get(Medoo::class), $di->get(RequestContext::class)));
        $c->singleton(ExamRepository::class, static fn (Container $di) => new ExamRepository($di->get(Medoo::class), $di->get(RequestContext::class)));

        // Services
        $c->singleton(AuditService::class, static fn (Container $di) => new AuditService(
            $di->get(AuditLogRepository::class),
            $di->get(RequestContext::class)
        ));
        $c->singleton(AuthService::class, static fn (Container $di) => new AuthService(
            $di->get('config'),
            $di->get(UserRepository::class),
            $di->get(SchoolRepository::class),
            $di->get(RefreshTokenRepository::class),
            $di->get(AuditService::class),
            $di->get(Medoo::class)
        ));
        $c->singleton(ImportService::class, static fn (Container $di) => new ImportService(
            $di->get(Medoo::class),
            $di->get(RequestContext::class),
            $di->get(AcademicYearRepository::class),
            $di->get(ClassRepository::class),
            $di->get(SubjectRepository::class),
            $di->get(OutcomeRepository::class),
            $di->get(StudentRepository::class),
            $di->get(UserRepository::class),
            $di->get(AuditService::class)
        ));

        $c->singleton(FormGeneratorService::class, static fn () => new FormGeneratorService());
        $c->singleton(ScoringService::class, static fn (Container $di) => new ScoringService(
            $di->get(Medoo::class),
            $di->get(RequestContext::class)
        ));
        $c->singleton(CommentEngineService::class, static fn () => new CommentEngineService());
        $c->singleton(AnalysisService::class, static fn (Container $di) => new AnalysisService(
            $di->get(Medoo::class),
            $di->get(RequestContext::class),
            $di->get(CommentEngineService::class),
            $di->get('config')
        ));
        $c->singleton(SmsProviderInterface::class, static function () use ($config): SmsProviderInterface {
            if (($config['sms']['provider'] ?? 'mock') === 'netgsm') {
                return new NetgsmProvider(
                    (string) ($config['sms']['netgsm']['usercode'] ?? ''),
                    (string) ($config['sms']['netgsm']['password'] ?? ''),
                    (string) ($config['sms']['netgsm']['header'] ?? 'OPTIKANALIZ')
                );
            }
            return new MockProvider();
        });
        $c->singleton(ShareLinkService::class, static fn (Container $di) => new ShareLinkService(
            $di->get(Medoo::class),
            $di->get(RequestContext::class),
            $di->get(AnalysisService::class),
            $di->get(AuditService::class),
            $di->get('config')
        ));
        $c->singleton(SmsService::class, static fn (Container $di) => new SmsService(
            $di->get(Medoo::class),
            $di->get(RequestContext::class),
            $di->get(SmsProviderFactory::class),
            $di->get(SchoolSmsSettingRepository::class),
            $di->get(ShareLinkService::class),
            $di->get(AuditService::class),
            $di->get('config')
        ));
        $c->singleton(MailService::class, static fn (Container $di) => new MailService($di->get('config')));
        $c->singleton(PdfService::class, static fn (Container $di) => new PdfService(
            $di->get(Medoo::class),
            $di->get(RequestContext::class),
            $di->get(AnalysisService::class),
            $di->get('config')
        ));
        $c->singleton(ExcelService::class, static fn (Container $di) => new ExcelService(
            $di->get(Medoo::class),
            $di->get(RequestContext::class),
            $di->get(AnalysisService::class)
        ));

        // Controllers
        $c->singleton(HealthController::class, static fn (Container $di) => new HealthController($di->get(Medoo::class), $di->get('config')));
        $c->singleton(AuthController::class, static fn (Container $di) => new AuthController($di->get(AuthService::class), $di->get(RequestContext::class), $di->get('config')));
        $c->singleton(DashboardController::class, static fn (Container $di) => new DashboardController(
            $di->get(Medoo::class),
            $di->get(RequestContext::class),
            $di->get(SchoolRepository::class),
            $di->get(StudentRepository::class),
            $di->get(TeacherAssignmentRepository::class)
        ));
        $c->singleton(SchoolController::class, static fn (Container $di) => new SchoolController(
            $di->get(SchoolRepository::class),
            $di->get(RequestContext::class),
            $di->get(AuditService::class),
            $di->get(Medoo::class),
            $di->get(UserRepository::class)
        ));
        $c->singleton(AcademicYearController::class, static fn (Container $di) => new AcademicYearController(
            $di->get(AcademicYearRepository::class),
            $di->get(ClassRepository::class),
            $di->get(Medoo::class),
            $di->get(RequestContext::class),
            $di->get(AuditService::class)
        ));
        $c->singleton(ClassController::class, static fn (Container $di) => new ClassController(
            $di->get(ClassRepository::class),
            $di->get(AcademicYearRepository::class),
            $di->get(AuditService::class)
        ));
        $c->singleton(SubjectController::class, static fn (Container $di) => new SubjectController(
            $di->get(SubjectRepository::class),
            $di->get(AuditService::class)
        ));
        $c->singleton(TeacherController::class, static fn (Container $di) => new TeacherController(
            $di->get(UserRepository::class),
            $di->get(TeacherAssignmentRepository::class),
            $di->get(ClassRepository::class),
            $di->get(SubjectRepository::class),
            $di->get(Medoo::class),
            $di->get(RequestContext::class),
            $di->get(AuditService::class)
        ));
        $c->singleton(StudentController::class, static fn (Container $di) => new StudentController(
            $di->get(StudentRepository::class),
            $di->get(ClassRepository::class),
            $di->get(AuditService::class),
            $di->get(RequestContext::class),
            $di->get(TeacherAssignmentRepository::class),
            $di->get(UserRepository::class),
            $di->get(Medoo::class)
        ));
        $c->singleton(ParentController::class, static fn (Container $di) => new ParentController(
            $di->get(UserRepository::class),
            $di->get(StudentRepository::class),
            $di->get(Medoo::class),
            $di->get(RequestContext::class),
            $di->get(AuditService::class)
        ));
        $c->singleton(OutcomeController::class, static fn (Container $di) => new OutcomeController(
            $di->get(OutcomeRepository::class)
        ));
        $c->singleton(ImportController::class, static fn (Container $di) => new ImportController(
            $di->get(ImportService::class),
            $di->get(RequestContext::class),
            $di->get('config')
        ));
        $c->singleton(TemplateController::class, static fn (Container $di) => new TemplateController(
            $di->get(FormTemplateRepository::class),
            $di->get(SchoolRepository::class),
            $di->get(FormGeneratorService::class),
            $di->get(RequestContext::class),
            $di->get(AuditService::class)
        ));
        $c->singleton(UploadController::class, static fn (Container $di) => new UploadController(
            $di->get(ExamRepository::class),
            $di->get(Medoo::class),
            $di->get(RequestContext::class),
            $di->get(AuditService::class),
            $di->get('config')
        ));
        $c->singleton(ResultController::class, static fn (Container $di) => new ResultController(
            $di->get(ExamRepository::class),
            $di->get(StudentRepository::class),
            $di->get(Medoo::class),
            $di->get(RequestContext::class),
            $di->get(AuditService::class),
            $di->get(ScoringService::class)
        ));
        $c->singleton(ExamController::class, static fn (Container $di) => new ExamController(
            $di->get(ExamRepository::class),
            $di->get(AcademicYearRepository::class),
            $di->get(ClassRepository::class),
            $di->get(SubjectRepository::class),
            $di->get(OutcomeRepository::class),
            $di->get(FormTemplateRepository::class),
            $di->get(Medoo::class),
            $di->get(RequestContext::class),
            $di->get(AuditService::class),
            $di->get(ScoringService::class),
            $di->get(StudentRepository::class),
            $di->get(FormGeneratorService::class)
        ));
        $c->singleton(AnalysisController::class, static fn (Container $di) => new AnalysisController(
            $di->get(ScoringService::class),
            $di->get(AnalysisService::class),
            $di->get(StudentRepository::class),
            $di->get(Medoo::class),
            $di->get(RequestContext::class),
            $di->get(AuditService::class),
            $di->get(TeacherAssignmentRepository::class)
        ));
        $c->singleton(ShareController::class, static fn (Container $di) => new ShareController(
            $di->get(ShareLinkService::class),
            $di->get(MailService::class)
        ));
        $c->singleton(SmsController::class, static fn (Container $di) => new SmsController(
            $di->get(SmsService::class),
            $di->get(RequestContext::class)
        ));
        $c->singleton(PublicResultController::class, static fn (Container $di) => new PublicResultController(
            $di->get(ShareLinkService::class)
        ));
        $c->singleton(NotificationController::class, static fn (Container $di) => new NotificationController(
            $di->get(Medoo::class),
            $di->get(RequestContext::class)
        ));
        $c->singleton(ReportController::class, static fn (Container $di) => new ReportController(
            $di->get(PdfService::class),
            $di->get(ExcelService::class),
            $di->get(StudentRepository::class),
            $di->get(RequestContext::class),
            $di->get(TeacherAssignmentRepository::class)
        ));
        $c->singleton(SystemController::class, static fn (Container $di) => new SystemController(
            $di->get(Medoo::class),
            $di->get(StudentRepository::class),
            $di->get(RequestContext::class),
            $di->get(AuditService::class),
            $di->get('config')
        ));
    }

    private function registerRoutes(array $config): void
    {
        $c = $this->container;
        $r = $this->router;

        // Global middleware
        $r->use(new CorsMiddleware($config['cors']['allowed_origins']));
        $r->use(new SecurityHeadersMiddleware($config['env'] === 'production'));

        $authMw = new AuthMiddleware(
            $c->get(AuthService::class),
            $c->get(UserRepository::class),
            $c->get(RequestContext::class)
        );
        $csrfMw = new CsrfMiddleware($config['cors']['allowed_origins']);
        $tenantOptionalMw = new TenantMiddleware($c->get(RequestContext::class), false);
        $tenantRequiredMw = new TenantMiddleware($c->get(RequestContext::class), true);
        $loginMax = ($config['env'] === 'testing') ? 1000 : 20;
        $loginRateLimit = new RateLimitMiddleware($config['storage_path'] . '/cache', 'auth_login', $loginMax, 60);

        $roles = static fn (array $allowed): RoleMiddleware => new RoleMiddleware($c->get(RequestContext::class), $allowed);
        $superOnly = [$authMw, $roles(['super_admin'])];
        $adminTenant = [$authMw, $roles(['super_admin', 'school_admin']), $tenantRequiredMw];
        $staffTenant = [$authMw, $roles(['super_admin', 'school_admin', 'teacher']), $tenantRequiredMw];

        // Public health
        $r->get('/api/v1/health', [HealthController::class, 'check']);

        // Auth routes
        $r->post('/api/v1/auth/login', [AuthController::class, 'login'], [$loginRateLimit]);
        $r->post('/api/v1/auth/select-context', [AuthController::class, 'selectContext'], [$loginRateLimit]);
        $r->post('/api/v1/auth/switch-context', [AuthController::class, 'switchContext'], [$authMw]);
        $r->post('/api/v1/auth/refresh', [AuthController::class, 'refresh'], [$csrfMw]);
        $r->post('/api/v1/auth/logout', [AuthController::class, 'logout'], [$csrfMw]);
        $r->get('/api/v1/auth/me', [AuthController::class, 'me'], [$authMw]);
        $r->post('/api/v1/auth/impersonate', [AuthController::class, 'impersonate'], $superOnly);
        $r->post('/api/v1/auth/stop-impersonation', [AuthController::class, 'stopImpersonation'], [$authMw]);

        // Dashboard
        $r->get('/api/v1/dashboard/summary', [DashboardController::class, 'summary'], [$authMw, $tenantOptionalMw]);
        $r->get('/api/v1/students/preview', [DashboardController::class, 'schoolStudentsPreview'], $staffTenant);

        // Schools
        $r->get('/api/v1/schools', [SchoolController::class, 'index'], $superOnly);
        $r->post('/api/v1/schools', [SchoolController::class, 'store'], $superOnly);
        $r->post('/api/v1/schools/{id}/principals', [SchoolController::class, 'addPrincipal'], $superOnly);
        $r->get('/api/v1/school/current', [SchoolController::class, 'showCurrent'], $adminTenant);
        $r->put('/api/v1/schools/{id}', [SchoolController::class, 'update'], [$authMw, $roles(['super_admin', 'school_admin']), $tenantOptionalMw]);

        // Academic Years & Promotion
        $r->get('/api/v1/academic-years', [AcademicYearController::class, 'index'], $staffTenant);
        $r->post('/api/v1/academic-years', [AcademicYearController::class, 'store'], $adminTenant);
        $r->post('/api/v1/academic-years/{id}/set-current', [AcademicYearController::class, 'setCurrent'], $adminTenant);
        $r->post('/api/v1/academic-years/promote', [AcademicYearController::class, 'promote'], $adminTenant);

        // Classes
        $r->get('/api/v1/classes', [ClassController::class, 'index'], $staffTenant);
        $r->post('/api/v1/classes', [ClassController::class, 'store'], $adminTenant);
        $r->put('/api/v1/classes/{id}', [ClassController::class, 'update'], $adminTenant);
        $r->put('/api/v1/classes/{id}/teachers', [TeacherController::class, 'syncClassTeachers'], $adminTenant);
        $r->delete('/api/v1/classes/{id}', [ClassController::class, 'destroy'], $adminTenant);

        // Subjects
        $r->get('/api/v1/subjects', [SubjectController::class, 'index'], $staffTenant);
        $r->post('/api/v1/subjects', [SubjectController::class, 'store'], $adminTenant);
        $r->put('/api/v1/subjects/{id}', [SubjectController::class, 'update'], $adminTenant);
        $r->delete('/api/v1/subjects/{id}', [SubjectController::class, 'destroy'], $adminTenant);

        // Teachers & Assignments
        $r->get('/api/v1/teachers', [TeacherController::class, 'index'], $adminTenant);
        $r->post('/api/v1/teachers', [TeacherController::class, 'store'], $adminTenant);
        $r->patch('/api/v1/teachers/{id}/toggle', [TeacherController::class, 'toggleActive'], $adminTenant);
        $r->put('/api/v1/teachers/{id}/classes', [TeacherController::class, 'syncTeacherClasses'], $adminTenant);
        $r->post('/api/v1/teachers/assignments', [TeacherController::class, 'assign'], $adminTenant);
        $r->delete('/api/v1/teachers/assignments/{id}', [TeacherController::class, 'removeAssignment'], $adminTenant);

        // Parents & Multi-Student Links (School Admin)
        $r->get('/api/v1/parents', [ParentController::class, 'index'], $adminTenant);
        $r->get('/api/v1/parents/lookup', [ParentController::class, 'lookupByPhone'], $adminTenant);
        $r->post('/api/v1/parents', [ParentController::class, 'store'], $adminTenant);
        $r->patch('/api/v1/parents/{id}/toggle', [ParentController::class, 'toggleActive'], $adminTenant);
        $r->post('/api/v1/parents/links', [ParentController::class, 'linkStudent'], $adminTenant);
        $r->delete('/api/v1/parents/links/{id}', [ParentController::class, 'unlinkStudent'], $adminTenant);

        // Students
        $r->get('/api/v1/students', [StudentController::class, 'index'], $staffTenant);
        $r->get('/api/v1/students/{id}', [StudentController::class, 'show'], $staffTenant);
        $r->post('/api/v1/students', [StudentController::class, 'store'], $staffTenant);
        $r->put('/api/v1/students/{id}', [StudentController::class, 'update'], $staffTenant);
        $r->post('/api/v1/students/{id}/account', [StudentController::class, 'createAccount'], $adminTenant);
        $r->post('/api/v1/students/{id}/parents', [ParentController::class, 'attachToStudent'], $adminTenant);
        $r->delete('/api/v1/students/{id}', [StudentController::class, 'destroy'], $adminTenant);

        // Outcomes (Static official curriculum catalog: LGS, TYT, AYT, KPSS — read-only)
        $staffOptTenant = [$authMw, $roles(['super_admin', 'school_admin', 'teacher']), $tenantOptionalMw];
        $adminOptTenant = [$authMw, $roles(['super_admin', 'school_admin']), $tenantOptionalMw];
        $r->get('/api/v1/outcomes', [OutcomeController::class, 'index'], $staffOptTenant);
        $r->post('/api/v1/outcomes', [OutcomeController::class, 'store'], $staffOptTenant);
        $r->put('/api/v1/outcomes/{id}', [OutcomeController::class, 'update'], $staffOptTenant);
        $r->delete('/api/v1/outcomes/{id}', [OutcomeController::class, 'destroy'], $staffOptTenant);

        // Bulk Excel Import (admins only; outcomes are static and cannot be imported)
        $r->get('/api/v1/import/template', [ImportController::class, 'template'], $staffTenant);
        $r->post('/api/v1/import/preview', [ImportController::class, 'preview'], $staffTenant);
        $r->post('/api/v1/import/commit', [ImportController::class, 'commit'], $staffTenant);

        // Form Templates (Super Admin manages global system templates; schools manage only their private templates)
        $r->get('/api/v1/templates', [TemplateController::class, 'index'], $staffOptTenant);
        $r->get('/api/v1/templates/{id}', [TemplateController::class, 'show'], $staffOptTenant);
        $r->get('/api/v1/templates/{id}/pdf', [TemplateController::class, 'downloadPdf'], $staffOptTenant);
        $r->post('/api/v1/templates', [TemplateController::class, 'store'], $adminOptTenant);
        $r->delete('/api/v1/templates/{id}', [TemplateController::class, 'destroy'], $adminOptTenant);

        // Exams & Answer Keys
        $r->get('/api/v1/exams', [ExamController::class, 'index'], [$authMw, $tenantRequiredMw]);
        $r->post('/api/v1/exams', [ExamController::class, 'store'], $staffTenant);
        $r->get('/api/v1/exams/{id}', [ExamController::class, 'show'], [$authMw, $tenantRequiredMw]);
        $r->put('/api/v1/exams/{id}', [ExamController::class, 'update'], $staffTenant);
        $r->delete('/api/v1/exams/{id}', [ExamController::class, 'destroy'], $adminTenant);
        $r->put('/api/v1/exams/{id}/answer-key', [ExamController::class, 'updateAnswerKey'], $staffTenant);
        $r->get('/api/v1/exams/{id}/answer-key/template', [ExamController::class, 'answerKeyTemplate'], $staffTenant);
        $r->post('/api/v1/exams/{id}/answer-key/import', [ExamController::class, 'importAnswerKey'], $staffTenant);
        $r->post('/api/v1/exams/{id}/questions/{q}/cancel', [ExamController::class, 'toggleQuestionCancel'], $staffTenant);
        $r->post('/api/v1/exams/{id}/personalized-forms/pdf', [ExamController::class, 'personalizedFormsPdf'], $staffTenant);

        // Uploads & OMR Results
        $r->get('/api/v1/exams/{id}/uploads', [UploadController::class, 'listByExam'], $staffTenant);
        $r->post('/api/v1/exams/{id}/uploads', [UploadController::class, 'store'], $staffTenant);
        $r->get('/api/v1/uploads/{id}/file', [UploadController::class, 'serveFile'], $staffTenant);
        $r->get('/api/v1/exams/{id}/results', [ResultController::class, 'index'], $staffTenant);
        $r->post('/api/v1/exams/{id}/results/bulk', [ResultController::class, 'bulkStore'], $staffTenant);
        $r->put('/api/v1/results/{id}/answers', [ResultController::class, 'updateAnswers'], $staffTenant);
        $r->put('/api/v1/results/{id}/open-ended', [AnalysisController::class, 'saveOpenEndedScores'], $staffTenant);
        $r->delete('/api/v1/results/{id}', [ResultController::class, 'destroy'], $staffTenant);

        // Scoring & Psychometric Analysis
        $r->post('/api/v1/exams/{id}/recalculate', [AnalysisController::class, 'recalculate'], $staffTenant);
        $r->get('/api/v1/exams/{id}/analysis/questions', [AnalysisController::class, 'questions'], $staffTenant);
        $r->get('/api/v1/exams/{id}/analysis/classes', [AnalysisController::class, 'classesAndQuality'], $staffTenant);
        $r->get('/api/v1/exams/{id}/analysis/students/{studentId}', [AnalysisController::class, 'studentExam'], [$authMw, $tenantRequiredMw]);
        $r->get('/api/v1/students/{id}/trend', [AnalysisController::class, 'studentTrend'], [$authMw, $tenantRequiredMw]);
        $r->put('/api/v1/students/{id}/target', [AnalysisController::class, 'saveStudentTarget'], [$authMw, $tenantRequiredMw]);
        $r->get('/api/v1/analysis/combined', [AnalysisController::class, 'combinedReport'], $staffTenant);

        // Sharing, Public Result Links, SMS Center, Email & Notifications
        $publicRateLimit = new RateLimitMiddleware(
            $config['storage_path'] . '/cache',
            'public_share',
            $config['env'] === 'testing' ? 1000 : 30,
            60
        );
        $smsRateLimit = new RateLimitMiddleware(
            $config['storage_path'] . '/cache',
            'sms_send',
            $config['env'] === 'testing' ? 1000 : 15,
            60
        );

        $r->post('/api/v1/exams/{id}/share/generate', [ShareController::class, 'generate'], $staffTenant);
        $r->get('/api/v1/exams/{id}/share/links', [ShareController::class, 'listLinks'], $staffTenant);
        $r->post('/api/v1/share/email', [ShareController::class, 'sendEmail'], $staffTenant);

        $r->get('/api/v1/sms/config', [SmsController::class, 'getConfig'], $adminTenant);
        $r->put('/api/v1/sms/config', [SmsController::class, 'updateConfig'], $adminTenant);
        $r->post('/api/v1/sms/config/test', [SmsController::class, 'testConfig'], $adminTenant);
        $r->post('/api/v1/sms/preview', [SmsController::class, 'preview'], $staffTenant);
        $r->post('/api/v1/sms/send', [SmsController::class, 'send'], array_merge($staffTenant, [$smsRateLimit]));
        $r->post('/api/v1/sms/queue/process', [SmsController::class, 'processQueue'], $staffTenant);
        $r->get('/api/v1/sms/logs', [SmsController::class, 'logs'], $staffTenant);
        $r->post('/api/v1/webhooks/sms/dlr', [SmsController::class, 'dlrWebhook']);

        $r->get('/api/v1/public/s/{code}', [PublicResultController::class, 'show'], [$publicRateLimit]);
        $r->post('/api/v1/public/s/{code}/verify', [PublicResultController::class, 'verify'], [$publicRateLimit]);

        $r->get('/api/v1/notifications', [NotificationController::class, 'index'], [$authMw]);
        $r->post('/api/v1/notifications/{id}/read', [NotificationController::class, 'markRead'], [$authMw]);
        $r->post('/api/v1/notifications/push-subscribe', [NotificationController::class, 'subscribePush'], [$authMw]);
        $r->delete('/api/v1/notifications/push-subscribe', [NotificationController::class, 'unsubscribePush'], [$authMw]);

        // Reports & Exports (PDF single/bulk ZIP, Class list PDF, Multi-sheet Excel)
        $r->get('/api/v1/exams/{id}/export/excel', [ReportController::class, 'exportExcel'], $staffTenant);
        $r->get('/api/v1/exams/{id}/export/pdf', [ReportController::class, 'exportPdf'], [$authMw, $tenantRequiredMw]);

        // Audit Logs, KVKK Tools, Backups & System Health
        $r->get('/api/v1/audit-logs', [SystemController::class, 'auditLogs'], $adminTenant);
        $r->get('/api/v1/kvkk/requests', [SystemController::class, 'listKvkkRequests'], $adminTenant);
        $r->post('/api/v1/kvkk/anonymize/{studentId}', [SystemController::class, 'anonymizeStudent'], $adminTenant);
        $r->post('/api/v1/kvkk/consent/{studentId}', [SystemController::class, 'recordKvkkConsent'], $adminTenant);
        $r->get('/api/v1/system/health', [SystemController::class, 'systemHealth'], [$authMw, $roles(['super_admin', 'school_admin'])]);
        $r->get('/api/v1/system/backups', [SystemController::class, 'listBackups'], $adminTenant);
        $r->post('/api/v1/system/backup', [SystemController::class, 'createBackup'], $adminTenant);
    }
}
