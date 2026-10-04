<?php

namespace App\Services\Billing;

/** Plan-gated capabilities (distinct from operational feature flags). */
enum Feature: string
{
    case AdvancedEditing = 'advanced_editing';
    case AiAssistant = 'ai_assistant';
    case Ocr = 'ocr';
    case ESignatures = 'esignatures';
    case Templates = 'templates';
    case VersionHistory = 'version_history';
    case TeamWorkspaces = 'team_workspaces';
    case Workflows = 'workflows';
    case AuditLogs = 'audit_logs';
    case AdvancedAnalytics = 'advanced_analytics';
    case ApiAccess = 'api_access';
    case Sso = 'sso';
    case WhiteLabel = 'white_label';
}
