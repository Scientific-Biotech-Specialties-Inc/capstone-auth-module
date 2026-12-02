<?php

namespace App\Services\Email;

use InvalidArgumentException;

class EmailTemplateRegistry
{
    private const TEMPLATES = [
        'welcome_temp_password' => [
            'view' => 'emails.transactional.welcome-temp-password',
            'subject' => 'Welcome to SBSI',
        ],
        'password_reset' => [
            'view' => 'emails.transactional.password-reset',
            'subject' => 'Reset Your Password',
        ],
        'email_verification' => [
            'view' => 'emails.transactional.email-verification',
            'subject' => 'Verify Your Email Address',
        ],
        'password_changed_confirmation' => [
            'view' => 'emails.transactional.password-changed',
            'subject' => 'Your Password Was Changed',
        ],
    ];

    public function getProviderTemplateId(string $templateKey): string
    {
        return $this->resolveTemplate($templateKey)['view'];
    }

    public function getDefaultSubject(string $templateKey): string
    {
        return $this->resolveTemplate($templateKey)['subject'];
    }

    /**
     * Render a transactional email template into HTML and plain-text bodies.
     *
     * @return array{html: string, text: string}
     */
    public function render(string $templateKey, array $params = []): array
    {
        $view = $this->resolveTemplate($templateKey)['view'];
        $html = view($view, $params)->render();

        return [
            'html' => $html,
            'text' => $this->toPlainText($html),
        ];
    }

    /**
     * @return array{view: string, subject: string}
     */
    private function resolveTemplate(string $templateKey): array
    {
        if (! isset(self::TEMPLATES[$templateKey])) {
            throw new InvalidArgumentException("Email template is not configured for [{$templateKey}].");
        }

        return self::TEMPLATES[$templateKey];
    }

    private function toPlainText(string $html): string
    {
        $body = preg_replace('/<head\b[^>]*>.*?<\/head>/is', '', $html) ?? $html;
        $body = preg_replace('/<(br|\/p|\/div|\/h[1-6]|\/tr)\b[^>]*>/i', "\n", $body) ?? $body;
        $text = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), static fn (string $line): bool => $line !== ''));

        return implode("\n", $lines);
    }
}
