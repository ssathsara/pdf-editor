<?php

namespace Database\Seeders;

use App\Models\FeatureFlag;
use Illuminate\Database\Seeder;

class FeatureFlagsSeeder extends Seeder
{
    public const FLAGS = [
        'ai_enabled' => 'AI assistant, summaries, extraction, rewrite, translation',
        'ocr_enabled' => 'OCR for scanned PDFs and images',
        'signatures_enabled' => 'E-signature requests',
        'workflows_enabled' => 'Approval/automation workflows',
        'team_workspaces' => 'Teams and shared team folders',
        'api_access' => 'Public API and API keys',
        'registration_enabled' => 'Allow new sign-ups',
        'inbound_email' => 'Email-to-document ingestion',
        'cloud_integrations' => 'Google Drive / Dropbox / OneDrive / Box import & export',
    ];

    public function run(): void
    {
        foreach (self::FLAGS as $key => $description) {
            // firstOrCreate: never override a value an admin changed.
            FeatureFlag::query()->firstOrCreate(['key' => $key], ['enabled' => true, 'description' => $description]);
        }
    }
}
