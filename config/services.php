<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'brevo' => [
        'key' => env('BREVO_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Never commit real keys. Use TEST keys (sk_test_…) while in sandbox.
    'paymongo' => [
        'base_url' => env('PAYMONGO_BASE_URL', 'https://api.paymongo.com/v1'),
        'secret_key' => env('PAYMONGO_SECRET_KEY'),
        'webhook_secret' => env('PAYMONGO_WEBHOOK_SECRET'),
    ],

    // Inquiry chatbot, first choice (bookease.chatbot.providers sets the order). Free plan,
    // no card: console.groq.com. The key is sent in the Authorization header, never the URL.
    'groq' => [
        'api_key' => env('GROQ_API_KEY'),
        'model' => env('GROQ_MODEL', 'openai/gpt-oss-120b'),
        'base_url' => env('GROQ_BASE_URL', 'https://api.groq.com/openai/v1'),
        'timeout' => (int) env('GROQ_TIMEOUT', 15),
        // Covers the model's short reasoning plus a 120-word answer.
        'max_output_tokens' => (int) env('GROQ_MAX_OUTPUT_TOKENS', 1024),
        // Each Groq model has its own free per-minute and per-day limits, so a second model helps.
        'fallback_models' => array_values(array_filter(array_map('trim', explode(',', (string) env('GROQ_FALLBACK_MODELS', 'openai/gpt-oss-20b'))))),
        // low/medium/high for reasoning models (gpt-oss); empty for models without reasoning.
        'reasoning_effort' => (string) env('GROQ_REASONING_EFFORT', 'low'),
    ],

    // Inquiry chatbot backup: asked when Groq is rate-limited or down.
    // The key is sent in the x-goog-api-key header, never in the URL.
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-flash-lite-latest'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 20),
        'max_output_tokens' => (int) env('GEMINI_MAX_OUTPUT_TOKENS', 1024),
        // Tried in order when the model above is overloaded, timing out or retired (comma-separated; empty = none).
        'fallback_models' => array_values(array_filter(array_map('trim', explode(',', (string) env('GEMINI_FALLBACK_MODELS', 'gemini-3.6-flash,gemini-3.5-flash-lite'))))),
        // Seconds for Gemini's attempts together (the whole assistant has bookease.chatbot.total_timeout).
        'total_timeout' => (int) env('GEMINI_TOTAL_TIMEOUT', 40),
        // How much the model "thinks" before answering: a level (e.g. low) or a token budget
        // (e.g. 512). Empty = the model's default. Less thinking = faster answers.
        'thinking' => (string) env('GEMINI_THINKING', ''),
    ],

    // "Continue with Google" (guests only). Free OAuth client from Google Cloud Console.
    // Leave the id/secret empty to hide the button.
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
