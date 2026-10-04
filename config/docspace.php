<?php

/*
|--------------------------------------------------------------------------
| DocSpace platform configuration
|--------------------------------------------------------------------------
| Operational defaults. Runtime-editable values (max upload size, allowed
| types, providers, feature flags) can be overridden by super admins via
| the system_settings / feature_flags tables — see App\Services\Settings.
*/

return [

    'frontend_path' => '/app',

    'storage' => [
        // Any Laravel disk: "documents" (local private) or "s3".
        'disk' => env('DOCUMENT_DISK', 'documents'),
        'temporary_url_minutes' => (int) env('DOCUMENT_TEMP_URL_MINUTES', 5),
    ],

    'uploads' => [
        'max_size_mb' => (int) env('UPLOAD_MAX_SIZE_MB', 100),
        'chunk_size_mb' => (int) env('UPLOAD_CHUNK_SIZE_MB', 5),
        'chunk_session_hours' => 24,
        'detect_duplicates' => true,

        // kind => [extension => [accepted sniffed MIME types]]
        'types' => [
            'pdf' => ['pdf' => ['application/pdf']],
            'image' => [
                'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
                'webp' => ['image/webp'], 'tif' => ['image/tiff'], 'tiff' => ['image/tiff'],
            ],
            'docx' => ['docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream']],
            'xlsx' => ['xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream']],
            'pptx' => ['pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream']],
        ],
        'editor_asset_mimes' => ['image/png', 'image/jpeg', 'image/webp'],
        'editor_asset_max_kb' => 10240,
    ],

    'retention' => [
        'trash_days' => (int) env('TRASH_RETENTION_DAYS', 30),
        'temporary_hours' => 24,
        'conversion_output_days' => 7,
    ],

    'binaries' => [
        'qpdf' => env('QPDF_BINARY', 'qpdf'),
        'ghostscript' => env('GHOSTSCRIPT_BINARY', 'gs'),
        'tesseract' => env('TESSERACT_BINARY', 'tesseract'),
        'libreoffice' => env('LIBREOFFICE_BINARY', 'soffice'),
        'pdftoppm' => env('PDFTOPPM_BINARY', 'pdftoppm'),
        'timeout' => (int) env('PDF_TOOL_TIMEOUT', 300),
    ],

    'redaction' => [
        'dpi' => 200,
    ],

    'malware' => [
        // null|clamav
        'driver' => env('MALWARE_SCANNER', 'null'),
        'clamav' => [
            'socket' => env('CLAMAV_SOCKET', 'tcp://127.0.0.1:3310'),
            'timeout' => 30,
        ],
    ],

    'ocr' => [
        'driver' => env('OCR_DRIVER', 'tesseract'),
        'default_languages' => env('OCR_LANGUAGES', 'eng'),
        'dpi' => 300,
    ],

    'ai' => [
        // null|openai|anthropic|gemini|local
        'provider' => env('AI_PROVIDER', 'null'),
        'embedding_provider' => env('AI_EMBEDDING_PROVIDER', env('AI_PROVIDER', 'null')),
        'timeout' => (int) env('AI_TIMEOUT', 60),
        'chunk_tokens' => 800,
        'chunk_overlap_tokens' => 120,
        'retrieval_top_k' => 8,
        'providers' => [
            'openai' => [
                'api_key' => env('OPENAI_API_KEY', env('AI_API_KEY')),
                'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
                'chat_model' => env('OPENAI_CHAT_MODEL', 'gpt-4.1-mini'),
                'embedding_model' => env('OPENAI_EMBEDDING_MODEL', 'text-embedding-3-small'),
            ],
            'anthropic' => [
                'api_key' => env('ANTHROPIC_API_KEY', env('AI_API_KEY')),
                'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com/v1'),
                'chat_model' => env('ANTHROPIC_CHAT_MODEL', 'claude-sonnet-5-5'),
                'version' => '2023-06-01',
            ],
            'gemini' => [
                'api_key' => env('GEMINI_API_KEY', env('AI_API_KEY')),
                'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
                'chat_model' => env('GEMINI_CHAT_MODEL', 'gemini-2.5-flash'),
                'embedding_model' => env('GEMINI_EMBEDDING_MODEL', 'text-embedding-004'),
            ],
            'local' => [
                // Any OpenAI-compatible server (Ollama, vLLM, LM Studio).
                'api_key' => env('LOCAL_AI_API_KEY'),
                'base_url' => env('LOCAL_AI_BASE_URL', 'http://localhost:11434/v1'),
                'chat_model' => env('LOCAL_AI_CHAT_MODEL', 'llama3.1'),
                'embedding_model' => env('LOCAL_AI_EMBEDDING_MODEL', 'nomic-embed-text'),
            ],
        ],
    ],

    'share_links' => [
        'token_bytes' => 32,
    ],

    'signatures' => [
        'default_expiry_days' => 30,
        'verification_code_minutes' => 15,
        'max_verification_attempts' => 5,
    ],

    'inbound_email' => [
        'domain' => env('INBOUND_EMAIL_DOMAIN', 'inbound.example.com'),
        'local_part' => 'documents',
        'webhook_secret' => env('INBOUND_EMAIL_WEBHOOK_SECRET'),
    ],

    'webhooks' => [
        'timeout' => 10,
        'max_attempts' => 6,
        'disable_after_failures' => 20,
    ],

    'billing' => [
        'provider' => env('BILLING_PROVIDER', 'manual'), // manual|stripe
        'default_plan' => 'free',
        'grace_days' => 7,
        'stripe' => [
            'secret' => env('STRIPE_SECRET'),
            'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        ],
    ],
];
