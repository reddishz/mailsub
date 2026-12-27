<?php

namespace Joomla\Plugin\System\Mailsub\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Content\Site\Helper\RouteHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

class MailsubHelper
{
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

        if ($row) {
            if ((int) $row->subscribed === 1) {
                return 'ok';
            }

            $query = $this->db->getQuery(true)
                ->update($this->db->quoteName('#__mailsub_subscribers'))
                ->set($this->db->quoteName('subscribed') . ' = 1')
                ->set($this->db->quoteName('modified') . ' = :modified')
                ->where($this->db->quoteName('id') . ' = :id')
                ->bind(':modified', $now)
                ->bind(':id', $row->id, ParameterType::INTEGER);
            $this->db->setQuery($query)->execute();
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
        }

        $this->notifyAdmin(
            Text::_('PLG_SYSTEM_MAILSUB_ADMIN_SUBSCRIBE_SUBJECT'),
            sprintf(Text::_('PLG_SYSTEM_MAILSUB_ADMIN_SUBSCRIBE_BODY'), $email)
        );

        return 'ok';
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
                Text::_('PLG_SYSTEM_MAILSUB_ADMIN_UNSUBSCRIBE_SUBJECT'),
                sprintf(Text::_('PLG_SYSTEM_MAILSUB_ADMIN_UNSUBSCRIBE_BODY'), $row->email)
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

        $subscribers = $this->activeSubscribers();
        $sent = 0;
        $title = (string) ($article->title ?? '');
        $link = $this->articleUrl($article);

        foreach ($subscribers as $subscriber) {
            $cancel = $this->siteRoot() . 'index.php?mailsub_cancel=' . rawurlencode($subscriber->token);

            if ($this->sendMail(
                $subscriber->email,
                sprintf(Text::_('PLG_SYSTEM_MAILSUB_MAIL_SUBJECT'), $title),
                sprintf(Text::_('PLG_SYSTEM_MAILSUB_MAIL_BODY'), $title, $link, $cancel)
            )) {
                $sent++;
            }
        }

        $this->markNotified($articleId, $sent);
        $this->notifyAdmin(
            Text::_('PLG_SYSTEM_MAILSUB_ADMIN_SENT_SUBJECT'),
            sprintf(Text::_('PLG_SYSTEM_MAILSUB_ADMIN_SENT_BODY'), $title, $sent)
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

    private function sendMail(string $to, string $subject, string $body): bool
    {
        try {
            $mailer = Factory::getMailer();
            $mailer->setSender([
                (string) $this->app->get('mailfrom'),
                (string) $this->app->get('fromname'),
            ]);
            $mailer->addRecipient($to);
            $mailer->setSubject($subject);
            $mailer->setBody($body);
            $mailer->send();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
