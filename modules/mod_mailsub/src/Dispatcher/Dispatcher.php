<?php

namespace Joomla\Module\Mailsub\Site\Dispatcher;

\defined('_JEXEC') or die;

use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;

class Dispatcher extends AbstractModuleDispatcher
{
    protected function getLayoutData(): array
    {
        $data = parent::getLayoutData();
        $data['mailsubSubscribed'] = $this->getApplication()->getInput()->cookie->get('mailsub_subscribed', '', 'STRING') === '1';

        return $data;
    }
}
