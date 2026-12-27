<?php

namespace Joomla\Plugin\System\Mailsub\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Event\Application\AfterRouteEvent;
use Joomla\CMS\Event\Model\AfterChangeStateEvent;
use Joomla\CMS\Event\Model\AfterSaveEvent;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;
use Joomla\Plugin\System\Mailsub\Helper\MailsubHelper;

final class Mailsub extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterRoute' => 'onAfterRoute',
            'onContentAfterSave' => 'onContentAfterSave',
            'onContentChangeState' => 'onContentChangeState',
        ];
    }

    public function onAfterRoute(AfterRouteEvent $event): void
    {
        $app = $event->getApplication();

        if (!$app->isClient('site')) {
            return;
        }

        $app->getLanguage()->load('plg_system_mailsub', JPATH_ADMINISTRATOR);
        $helper = $this->helper();
        $input = $app->getInput();
        $cancel = $input->getString('mailsub_cancel', '');

        if ($cancel !== '') {
            $result = $helper->cancel($cancel);
            $message = $result === 'ok'
                ? Text::_('PLG_SYSTEM_MAILSUB_CANCEL_OK')
                : Text::_('PLG_SYSTEM_MAILSUB_CANCEL_INVALID');
            $app->setHeader('Content-Type', 'text/html; charset=utf-8', true);
            echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>'
                . htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
                . '</title></head><body><p>'
                . htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
                . '</p></body></html>';
            $app->close();
        }

        if ($input->getInt('mailsub_subscribe') !== 1) {
            return;
        }

        if (!$helper->allowSubscribeAttempt()) {
            $app->enqueueMessage(Text::_('PLG_SYSTEM_MAILSUB_SUBSCRIBE_LIMIT'), 'error');

            return;
        }

        if (!Session::checkToken('post')) {
            $app->enqueueMessage(Text::_('PLG_SYSTEM_MAILSUB_SUBSCRIBE_ERROR'), 'error');

            return;
        }

        $result = $helper->subscribe($input->getString('mailsub_email', ''));

        if ($result === 'ok') {
            $helper->markLocalSubscribed();
            $app->enqueueMessage(Text::_('PLG_SYSTEM_MAILSUB_SUBSCRIBE_OK'));
        } elseif ($result === 'invalid') {
            $app->enqueueMessage(Text::_('PLG_SYSTEM_MAILSUB_SUBSCRIBE_INVALID'), 'error');
        } else {
            $app->enqueueMessage(Text::_('PLG_SYSTEM_MAILSUB_SUBSCRIBE_ERROR'), 'error');
        }
    }

    public function onContentAfterSave(AfterSaveEvent $event): void
    {
        if ($event->getContext() !== 'com_content.article') {
            return;
        }

        $this->helper()->notifyArticle($event->getItem());
    }

    public function onContentChangeState(AfterChangeStateEvent $event): void
    {
        if ($event->getContext() !== 'com_content.article' || $event->getValue() !== 1) {
            return;
        }

        $helper = $this->helper();

        foreach ($event->getPks() as $pk) {
            $article = $helper->loadArticle((int) $pk);

            if ($article) {
                $helper->notifyArticle($article);
            }
        }
    }

    private function helper(): MailsubHelper
    {
        $app = $this->getApplication() ?: \Joomla\CMS\Factory::getApplication();
        $language = $app->getLanguage() ?: \Joomla\CMS\Factory::getLanguage();

        if ($language) {
            $language->load('plg_system_mailsub', JPATH_ADMINISTRATOR);
        }

        $db = $this->getDatabase() ?: \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);

        return new MailsubHelper($db, $app, $this->params);
    }
}
