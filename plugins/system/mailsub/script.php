<?php

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

class PlgSystemMailsubInstallerScript
{
    public function postflight($type, $adapter): void
    {
        if ($type !== 'install') {
            return;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $now = Factory::getDate()->toSql();
        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__content'))
            ->where($db->quoteName('state') . ' = 1');
        $ids = $db->setQuery($query)->loadColumn() ?: [];

        foreach ($ids as $id) {
            $articleId = (int) $id;
            $sent = 0;
            $insert = $db->getQuery(true)
                ->insert($db->quoteName('#__mailsub_notified'))
                ->columns($db->quoteName(['article_id', 'notified_at', 'sent_count']))
                ->values(':id, :notified, :sent')
                ->bind(':id', $articleId, \Joomla\Database\ParameterType::INTEGER)
                ->bind(':notified', $now)
                ->bind(':sent', $sent, \Joomla\Database\ParameterType::INTEGER);
            $db->setQuery($insert)->execute();
        }
    }
}
