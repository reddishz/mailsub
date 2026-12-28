<?php

namespace Joomla\Plugin\System\Mailsub\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Content\Site\Helper\RouteHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;
use Joomla\Utilities\IpHelper;

class MailsubHelper
{
    private ?MailContent $content = null;

    public function __construct(
        private DatabaseInterface $db,
        private CMSApplicationInterface $app,
        private Registry $params
    ) {
    }

    public function subscribe(string $email): string
    {
        $email = strtolower(trim($email));

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'invalid';
        }

        $now = Factory::getDate()->toSql();
        $row = $this->findByEmail($email);
        $entered = false;
        $token = '';

        if ($row) {
            if ((int) $row->subscribed === 1) {
                return 'ok';
            }

            $token = (string) $row->token;
            $query = $this->db->getQuery(true)
                ->update($this->db->quoteName('#__mailsub_subscribers'))
                ->set($this->db->quoteName('subscribed') . ' = 1')
                ->set($this->db->quoteName('modified') . ' = :modified')
                ->where($this->db->quoteName('id') . ' = :id')
                ->bind(':modified', $now)
                ->bind(':id', $row->id, ParameterType::INTEGER);
            $this->db->setQuery($query)->execute();
            $entered = true;
        } else {
            $token = bin2hex(random_bytes(32));
            $subscribed = 1;
            $query = $this->db->getQuery(true)
                ->insert($this->db->quoteName('#__mailsub_subscribers'))
                ->columns($this->db->quoteName(['email', 'token', 'subscribed', 'created', 'modified']))
                ->values(':email, :token, :subscribed, :created, :modified')
                ->bind(':email', $email)
                ->bind(':token', $token)
                ->bind(':subscribed', $subscribed, ParameterType::INTEGER)
                ->bind(':created', $now)
                ->bind(':modified', $now);
            $this->db->setQuery($query)->execute();
            $entered = true;
        }

        if ($entered) {
            $this->sendReceipt($email, $token);
        }

        $this->notifyAdmin(
            $this->content()->text('ADMIN_SUBSCRIBE_SUBJECT'),
            $this->content()->text('ADMIN_SUBSCRIBE_BODY', $email)
        );

        return 'ok';
    }

    public function allowSubscribeAttempt(): bool
    {
        $ip = IpHelper::getIp();

        if ($ip === '') {
            $ip = 'unknown';
        }

        $dir = JPATH_CACHE . '/mailsub';

        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return true;
        }

        $file = $dir . '/' . hash('sha256', $ip) . '.json';
        $handle = @fopen($file, 'c+');

        if ($handle === false) {
            return true;
        }

        flock($handle, LOCK_EX);
        $raw = stream_get_contents($handle);
        $data = json_decode($raw !== false ? $raw : '', true);
        $now = time();
        $start = (int) ($data['start'] ?? 0);
        $count = (int) ($data['count'] ?? 0);

        if ($start < 1 || ($now - $start) >= 600) {
            $start = $now;
            $count = 0;
        }

        if ($count >= 5) {
            flock($handle, LOCK_UN);
            fclose($handle);

            return false;
        }

        $count++;
        rewind($handle);
        ftruncate($handle, 0);
        fwrite($handle, json_encode(['start' => $start, 'count' => $count]));
        fflush($handle);
        flock($handle, LOCK_UN);
        fclose($handle);

        return true;
    }

    public function markLocalSubscribed(): void
    {
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

        setcookie('mailsub_subscribed', '1', [
            'expires' => time() + 31536000,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE['mailsub_subscribed'] = '1';
    }

    public function cancel(string $token): string
    {
        $token = trim($token);

        if ($token === '' || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return 'invalid';
        }

        $query = $this->db->getQuery(true)
            ->select('*')
            ->from($this->db->quoteName('#__mailsub_subscribers'))
            ->where($this->db->quoteName('token') . ' = :token')
            ->bind(':token', $token);
        $row = $this->db->setQuery($query)->loadObject();

        if (!$row) {
            return 'invalid';
        }

        if ((int) $row->subscribed === 1) {
            $now = Factory::getDate()->toSql();
            $query = $this->db->getQuery(true)
                ->update($this->db->quoteName('#__mailsub_subscribers'))
                ->set($this->db->quoteName('subscribed') . ' = 0')
                ->set($this->db->quoteName('modified') . ' = :modified')
                ->where($this->db->quoteName('id') . ' = :id')
                ->bind(':modified', $now)
                ->bind(':id', $row->id, ParameterType::INTEGER);
            $this->db->setQuery($query)->execute();

            $this->notifyAdmin(
                $this->content()->text('ADMIN_UNSUBSCRIBE_SUBJECT'),
                $this->content()->text('ADMIN_UNSUBSCRIBE_BODY', (string) $row->email)
            );
        }

        return 'ok';
    }

    public function notifyArticle(object $article): void
    {
        $articleId = (int) ($article->id ?? 0);

        if ($articleId < 1 || (int) ($article->state ?? 0) !== 1) {
            return;
        }

        if ($this->alreadyNotified($articleId)) {
            return;
        }

        // The saved row carries the intro text, meta description and images in one known form.
        $article = $this->loadArticle($articleId) ?? $article;
        $subscribers = $this->activeSubscribers();
        $sent = 0;
        $title = (string) ($article->title ?? '');
        $link = $this->articleUrl($article);

        foreach ($subscribers as $subscriber) {
            $mail = $this->content()->article($article, $link, $this->cancelUrl((string) $subscriber->token));

            if ($this->sendMail($subscriber->email, $mail['subject'], $mail['text'], $mail['html'])) {
                $sent++;
            }
        }

        $this->markNotified($articleId, $sent);
        $this->notifyAdmin(
            $this->content()->text('ADMIN_SENT_SUBJECT'),
            $this->content()->text('ADMIN_SENT_BODY', $title, $sent)
        );
    }

    public function loadArticle(int $id): ?object
    {
        $query = $this->db->getQuery(true)
            ->select('*')
            ->from($this->db->quoteName('#__content'))
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $this->db->setQuery($query)->loadObject() ?: null;
    }

    private function findByEmail(string $email): ?object
    {
        $query = $this->db->getQuery(true)
            ->select('*')
            ->from($this->db->quoteName('#__mailsub_subscribers'))
            ->where($this->db->quoteName('email') . ' = :email')
            ->bind(':email', $email);

        return $this->db->setQuery($query)->loadObject() ?: null;
    }

    private function alreadyNotified(int $articleId): bool
    {
        $query = $this->db->getQuery(true)
            ->select('1')
            ->from($this->db->quoteName('#__mailsub_notified'))
            ->where($this->db->quoteName('article_id') . ' = :id')
            ->bind(':id', $articleId, ParameterType::INTEGER);

        return (bool) $this->db->setQuery($query)->loadResult();
    }

    private function markNotified(int $articleId, int $sent): void
    {
        $now = Factory::getDate()->toSql();
        $query = $this->db->getQuery(true)
            ->insert($this->db->quoteName('#__mailsub_notified'))
            ->columns($this->db->quoteName(['article_id', 'notified_at', 'sent_count']))
            ->values(':id, :notified, :sent')
            ->bind(':id', $articleId, ParameterType::INTEGER)
            ->bind(':notified', $now)
            ->bind(':sent', $sent, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();
    }

    /**
     * @return  object[]
     */
    private function activeSubscribers(): array
    {
        $query = $this->db->getQuery(true)
            ->select('*')
            ->from($this->db->quoteName('#__mailsub_subscribers'))
            ->where($this->db->quoteName('subscribed') . ' = 1');

        return $this->db->setQuery($query)->loadObjectList() ?: [];
    }

    private function articleUrl(object $article): string
    {
        $this->app->bootComponent('com_content');
        $route = RouteHelper::getArticleRoute(
            (int) $article->id . ':' . ($article->alias ?? ''),
            (int) ($article->catid ?? 0),
            $article->language ?? null
        );

        return $this->siteUrl(Route::link('site', $route, false));
    }

    private function siteRoot(): string
    {
        $live = trim((string) $this->app->get('live_site', ''));

        if ($live !== '') {
            return rtrim($live, '/') . '/';
        }

        $root = Uri::root();
        $root = preg_replace('#/administrator/?$#', '/', $root) ?? $root;

        return rtrim($root, '/') . '/';
    }

    private function siteUrl(string $path): string
    {
        $path = trim(html_entity_decode($path, ENT_QUOTES, 'UTF-8'));

        if ($path === '') {
            return $this->siteRoot();
        }

        if (preg_match('#^https?://#i', $path)) {
            return preg_replace('#^(https?://[^/]+)/administrator/#', '$1/', $path) ?? $path;
        }

        $path = '/' . ltrim($path, '/');
        $path = preg_replace('#^/administrator/#', '/', $path) ?? $path;
        $root = $this->siteRoot();

        if (str_ends_with(rtrim($root, '/'), '/index.php') && str_starts_with($path, '/index.php/')) {
            $path = substr($path, 10);
        }

        return rtrim($root, '/') . $path;
    }

    private function notifyAdmin(string $subject, string $body): void
    {
        $to = $this->adminAddress();

        if ($to === '') {
            return;
        }

        $this->sendMail($to, $subject, $body);
    }

    private function adminAddress(): string
    {
        $configured = strtolower(trim((string) $this->params->get('admin_email', '')));

        if ($configured !== '' && filter_var($configured, FILTER_VALIDATE_EMAIL)) {
            return $configured;
        }

        $mailfrom = strtolower(trim((string) $this->app->get('mailfrom', '')));

        if ($mailfrom !== '' && filter_var($mailfrom, FILTER_VALIDATE_EMAIL)) {
            return $mailfrom;
        }

        return '';
    }

    private function sendReceipt(string $email, string $token): void
    {
        $mail = $this->content()->receipt($this->cancelUrl($token));
        $this->sendMail($email, $mail['subject'], $mail['text'], $mail['html']);
    }

    private function content(): MailContent
    {
        return $this->content ??= new MailContent((string) $this->app->get('sitename', ''), $this->siteRoot());
    }

    private function cancelUrl(string $token): string
    {
        return $this->siteRoot() . 'index.php?mailsub_cancel=' . rawurlencode($token);
    }

    private function sendMail(string $to, string $subject, string $text, string $html = ''): bool
    {
        try {
            $mailer = Factory::getMailer();
            $mailer->setSender([
                (string) $this->app->get('mailfrom'),
                (string) $this->app->get('fromname'),
            ]);
            $mailer->addRecipient($to);
            $mailer->setSubject($subject);

            if ($html !== '') {
                $mailer->isHtml(true);
                $mailer->setBody($html);
                $mailer->AltBody = $text;
            } else {
                $mailer->setBody($text);
            }

            $mailer->send();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
