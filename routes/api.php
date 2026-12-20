<?php

use App\Http\Controllers\Api\V1\Admin\AnalyticsController;
use App\Http\Controllers\Api\V1\Admin\AuditLogController;
use App\Http\Controllers\Api\V1\Admin\CompanySettingsController;
use App\Http\Controllers\Api\V1\Admin\CompanyUserController;
use App\Http\Controllers\Api\V1\Admin\TicketCategoryController;
use App\Http\Controllers\Api\V1\Admin\WebhookController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\CompanyRegistrationController;
use App\Http\Controllers\Api\V1\Customer\TicketAttachmentController;
use App\Http\Controllers\Api\V1\Customer\TicketController;
use App\Http\Controllers\Api\V1\Customer\TicketFeedbackController;
use App\Http\Controllers\Api\V1\Customer\TicketMessageController;
use App\Http\Controllers\Api\V1\Knowledge\KnowledgeDocumentController;
use App\Http\Controllers\Api\V1\Monitoring\AgentExecutionController;
use App\Http\Controllers\Api\V1\Support\EscalationController;
use App\Http\Controllers\Api\V1\Support\SupportTicketController;
use App\Http\Controllers\Api\V1\Support\TicketAiAnalysisController;
use App\Http\Controllers\Api\V1\Support\TicketAiDraftController;
use App\Http\Controllers\Api\V1\Support\TicketAssignmentController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Public auth endpoints
    Route::prefix('auth')->group(function () {
        Route::post('/register-company', CompanyRegistrationController::class);
        Route::post('/register-customer', [AuthController::class, 'registerCustomer']);
        Route::post('/login', [AuthController::class, 'login']);
    });

    // Authenticated endpoints
    Route::middleware(['auth:sanctum', 'throttle:api-standard'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);

        // Tenant-scoped endpoints
        Route::middleware('tenant')->group(function () {
            // Shared tenant lookup (active categories for ticket forms & filters)
            Route::get('/categories', [TicketCategoryController::class, 'index']);

            // Customer portal endpoints
            Route::get('/tickets', [TicketController::class, 'index']);
            Route::post('/tickets', [TicketController::class, 'store']);
            Route::get('/tickets/{ticket}', [TicketController::class, 'show']);
            Route::post('/tickets/{ticket}/messages', [TicketMessageController::class, 'store']);
            Route::post('/tickets/{ticket}/attachments', [TicketAttachmentController::class, 'store']);
            Route::get('/tickets/{ticket}/attachments/{attachment}', [TicketAttachmentController::class, 'download']);
            Route::post('/tickets/{ticket}/feedback', [TicketFeedbackController::class, 'store']);

            // Support team dashboard endpoints
            Route::prefix('support')
                ->middleware('role:support_agent,support_manager,company_admin')
                ->group(function () {
                    Route::get('/tickets', [SupportTicketController::class, 'index']);
                    Route::get('/tickets/{ticket}', [SupportTicketController::class, 'show']);
                    Route::post('/tickets/{ticket}/assign', [TicketAssignmentController::class, 'assign']);
                    Route::patch('/tickets/{ticket}/priority', [SupportTicketController::class, 'updatePriority']);
                    Route::patch('/tickets/{ticket}/status', [SupportTicketController::class, 'updateStatus']);
                    Route::post('/tickets/{ticket}/reply', [SupportTicketController::class, 'reply']);
                    Route::post('/tickets/{ticket}/resolve', [SupportTicketController::class, 'resolve']);
                    Route::post('/tickets/{ticket}/escalate', [EscalationController::class, 'store']);
                    Route::get('/escalations', [EscalationController::class, 'index']);
                    Route::patch('/escalations/{escalation}/resolve', [EscalationController::class, 'resolve']);
                    Route::post('/tickets/{ticket}/ai/analyze', [TicketAiAnalysisController::class, 'analyze'])
                        ->middleware('throttle:ai-operations');
                    Route::post('/tickets/{ticket}/ai/apply-triage', [TicketAiAnalysisController::class, 'applyTriage']);
                    Route::post('/tickets/{ticket}/ai/drafts/{draft}/approve', [TicketAiDraftController::class, 'approve']);
                    Route::post('/tickets/{ticket}/ai/drafts/{draft}/reject', [TicketAiDraftController::class, 'reject']);
                    Route::get('/agents', [TicketAssignmentController::class, 'agents']);
                });

            // Agent monitoring endpoints
            Route::middleware('role:support_agent,support_manager,company_admin')->group(function () {
                Route::get('/agent-executions', [AgentExecutionController::class, 'index']);
                Route::get('/agent-executions/{execution}', [AgentExecutionController::class, 'show']);
                Route::get('/tickets/{ticket}/agent-activity', [AgentExecutionController::class, 'ticketActivity']);
                Route::post('/workflow-runs/{workflowRun}/retry', [AgentExecutionController::class, 'retry'])
                    ->middleware('throttle:ai-operations');
            });

            // Knowledge base endpoints (RAG)
            Route::prefix('knowledge')->group(function () {
                Route::middleware('role:support_agent,support_manager,company_admin')->group(function () {
                    Route::get('/documents', [KnowledgeDocumentController::class, 'index']);
                    Route::get('/documents/{document}', [KnowledgeDocumentController::class, 'show']);
                    Route::post('/search', [KnowledgeDocumentController::class, 'search']);
                });

                Route::middleware('role:support_manager,company_admin')->group(function () {
                    Route::post('/documents', [KnowledgeDocumentController::class, 'store']);
                    Route::patch('/documents/{document}', [KnowledgeDocumentController::class, 'update']);
                    Route::post('/documents/{document}/reindex', [KnowledgeDocumentController::class, 'reindex']);
                    Route::delete('/documents/{document}', [KnowledgeDocumentController::class, 'destroy']);
                });
            });

            // Admin & manager endpoints
            Route::prefix('admin')->group(function () {
                Route::middleware('role:support_manager,company_admin')->group(function () {
                    Route::get('/analytics', [AnalyticsController::class, 'index']);
                    Route::post('/categories', [TicketCategoryController::class, 'store']);
                    Route::patch('/categories/{category}', [TicketCategoryController::class, 'update']);
                    Route::delete('/categories/{category}', [TicketCategoryController::class, 'destroy']);
                });

                Route::middleware('role:company_admin')->group(function () {
                    Route::get('/settings', [CompanySettingsController::class, 'show']);
                    Route::patch('/settings', [CompanySettingsController::class, 'update']);
                    Route::get('/webhooks', [WebhookController::class, 'index']);
                    Route::post('/webhooks', [WebhookController::class, 'store']);
                    Route::patch('/webhooks/{webhook}', [WebhookController::class, 'update']);
                    Route::delete('/webhooks/{webhook}', [WebhookController::class, 'destroy']);
                    Route::get('/webhooks/{webhook}/deliveries', [WebhookController::class, 'deliveries']);
                    Route::post('/webhooks/{webhook}/test', [WebhookController::class, 'test']);
                    Route::get('/users', [CompanyUserController::class, 'index']);
                    Route::post('/users', [CompanyUserController::class, 'store']);
                    Route::patch('/users/{user}/role', [CompanyUserController::class, 'updateRole']);
                    Route::get('/audit-logs', [AuditLogController::class, 'index']);
                });
            });
        });
    });
});
