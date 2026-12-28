<?php

namespace Joomla\Plugin\System\Mailsub\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Language\LanguageHelper;

/**
 * Builds the subject, HTML body and plain text body of outgoing mails.
 */
class MailContent
{
    private const EXTENSION = 'plg_system_mailsub';
    private const FALLBACK_LANGUAGE = 'en-GB';
    private const SUMMARY_LENGTH = 200;

    private Language $language;

    public function __construct(private string $siteName, private string $siteRoot)
    {
        $this->language = $this->siteLanguage();
    }

    public function text(string $key, string|int ...$values): string
    {
        $text = $this->language->_('PLG_SYSTEM_MAILSUB_' . $key);

        return $values ? sprintf($text, ...$values) : $text;
    }

    /**
     * @return  array{subject: string, html: string, text: string}
     */
    public function article(object $article, string $link, string $cancel): array
    {
        $title = trim((string) ($article->title ?? ''));

        return $this->build(
            $this->text('MAIL_SUBJECT', $title),
            $this->text('MAIL_HEADER', $this->siteName),
            $title,
            $this->summary($article),
            $this->text('MAIL_REASON', $this->siteName),
            $cancel,
            $this->cover($article),
            $link
        );
    }

    /**
     * @return  array{subject: string, html: string, text: string}
     */
    public function receipt(string $cancel): array
    {
        $subject = $this->text('RECEIPT_SUBJECT');

        return $this->build(
            $subject,
            $this->siteName,
            $subject,
            $this->text('RECEIPT_TEXT'),
            $this->text('RECEIPT_REASON', $this->siteName),
            $cancel
        );
    }

    /**
     * Mails follow the default language of the site front end, not the language of
     * the application (administrator, API, CLI) that happens to trigger them.
     */
    private function siteLanguage(): Language
    {
        $tag = (string) ComponentHelper::getParams('com_languages')->get('site', self::FALLBACK_LANGUAGE);

        if (!LanguageHelper::exists($tag, JPATH_SITE)) {
            $tag = self::FALLBACK_LANGUAGE;
        }

        $language = Factory::getContainer()->get(LanguageFactoryInterface::class)->createLanguage($tag);
        $own = JPATH_PLUGINS . '/system/mailsub';

        // The plugin's own files come first, so they also work when a language pack was added after installation.
        $language->load(self::EXTENSION, $own, self::FALLBACK_LANGUAGE, false, false);
        $language->load(self::EXTENSION, $own, $tag, false, false);
        $language->load(self::EXTENSION, JPATH_ADMINISTRATOR, $tag, false, false);

        return $language;
    }

    private function summary(object $article): string
    {
        $summary = $this->plain((string) ($article->introtext ?? ''));

        if ($summary === '') {
            $summary = $this->plain((string) ($article->metadesc ?? ''));
        }

        if (mb_strlen($summary, 'UTF-8') <= self::SUMMARY_LENGTH) {
            return $summary;
        }

        return rtrim(mb_substr($summary, 0, self::SUMMARY_LENGTH, 'UTF-8')) . '…';
    }

    private function plain(string $html): string
    {
        $text = preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', ' ', $html) ?? $html;
        $text = preg_replace('#<(?:br|hr|/?(?:p|div|li|ul|ol|h[1-6]|tr|td|th|table|blockquote|pre|figure|figcaption|section|article))\b[^>]*>#i', ' ', $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text) ?? $text);
    }

    private function cover(object $article): string
    {
        $images = $article->images ?? '';
        $images = \is_string($images) ? json_decode($images, true) : (array) $images;

        if (!\is_array($images)) {
            return '';
        }

        foreach (['image_fulltext', 'image_intro'] as $field) {
            $raw = trim((string) ($images[$field] ?? ''));

            if ($raw !== '') {
                return $this->imageUrl($raw);
            }
        }

        return '';
    }

    private function imageUrl(string $raw): string
    {
        $url = trim((string) (HTMLHelper::_('cleanImageURL', $raw)->url ?? $raw));

        if (str_starts_with($url, '//')) {
            $url = 'https:' . $url;
        } elseif (!preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) {
            $url = $this->siteRoot . ltrim($url, '/');
        }

        if (!preg_match('#^https?://#i', $url)) {
            return '';
        }

        return preg_replace_callback(
            '/[^\x21-\x7E]/',
            static fn (array $match): string => rawurlencode($match[0]),
            $url
        ) ?? $url;
    }

    /**
     * @return  array{subject: string, html: string, text: string}
     */
    private function build(
        string $subject,
        string $header,
        string $title,
        string $summary,
        string $reason,
        string $cancel,
        string $cover = '',
        string $link = ''
    ): array {
        $text = [$header, $title];

        if ($summary !== '') {
            $text[] = $summary;
        }

        if ($link !== '') {
            $text[] = $this->text('MAIL_READ') . "\n" . $link;
        }

        $text[] = "--\n" . $reason . "\n" . $this->text('MAIL_CANCEL_PLAIN') . "\n" . $cancel;

        return [
            'subject' => $subject,
            'html' => $this->html($subject, $header, $title, $summary, $reason, $cancel, $cover, $link),
            'text' => implode("\n\n", $text) . "\n",
        ];
    }

    private function html(
        string $subject,
        string $header,
        string $title,
        string $summary,
        string $reason,
        string $cancel,
        string $cover,
        string $link
    ): string {
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $font = "font-family:-apple-system,'Segoe UI','PingFang SC','Microsoft YaHei',Arial,sans-serif;";
        $rows = [];
        $rows[] = '<p style="margin:0;font-size:14px;line-height:1.5;color:#777777;">' . $e($header) . '</p>';

        if ($cover !== '') {
            $image = '<img src="' . $e($cover) . '" alt="" width="536" style="display:block;width:100%;max-width:536px;height:auto;border:0;border-radius:6px;">';
            $rows[] = '<div style="margin:16px 0 0;">' . $image . '</div>';
        }

        $rows[] = '<h1 style="margin:18px 0 0;font-size:22px;line-height:1.4;font-weight:bold;color:#222222;">' . $e($title) . '</h1>';

        if ($summary !== '') {
            $rows[] = '<p style="margin:12px 0 0;font-size:16px;line-height:1.75;color:#444444;">' . $e($summary) . '</p>';
        }

        if ($link !== '') {
            $rows[] = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:22px 0 0;"><tr>'
                . '<td bgcolor="#c4512d" style="border-radius:6px;"><a href="' . $e($link)
                . '" style="display:inline-block;padding:11px 26px;font-size:16px;line-height:1.4;color:#ffffff;text-decoration:none;">'
                . $e($this->text('MAIL_READ')) . '</a></td></tr></table>';
        }

        $rows[] = '<div style="margin:26px 0 0;padding:16px 0 0;border-top:1px solid #e4e1d8;font-size:13px;line-height:1.7;color:#888888;">'
            . $e($reason) . '<br>' . $e($this->text('MAIL_CANCEL_HINT'))
            . ' <a href="' . $e($cancel) . '" style="color:#666666;text-decoration:underline;">' . $e($this->text('MAIL_CANCEL')) . '</a></div>';

        return '<!DOCTYPE html>' . "\n"
            . '<html lang="' . $e($this->language->getTag()) . '" dir="' . ($this->language->isRtl() ? 'rtl' : 'ltr') . '">'
            . '<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . $e($subject) . '</title></head>' . "\n"
            . '<body style="margin:0;padding:0;background:#f3f1ec;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f3f1ec"><tr><td align="center" style="padding:24px 12px;">' . "\n"
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="max-width:600px;border-radius:8px;"><tr>'
            . '<td style="padding:28px 32px;text-align:start;' . $font . '">' . "\n"
            . implode("\n", $rows) . "\n"
            . '</td></tr></table></td></tr></table></body></html>';
    }
}
