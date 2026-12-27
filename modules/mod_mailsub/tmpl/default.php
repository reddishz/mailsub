<?php

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

$form = static function () use ($module): void {
	?>
<form class="mod-mailsub" action="<?php echo htmlspecialchars(Uri::getInstance()->toString(), ENT_QUOTES, 'UTF-8'); ?>" method="post">
	<label for="mod-mailsub-email-<?php echo (int) $module->id; ?>"><?php echo Text::_('MOD_MAILSUB_EMAIL_LABEL'); ?></label>
	<input id="mod-mailsub-email-<?php echo (int) $module->id; ?>" type="email" name="mailsub_email" required="required" />
	<button type="submit"><?php echo Text::_('MOD_MAILSUB_SUBMIT'); ?></button>
	<input type="hidden" name="mailsub_subscribe" value="1" />
	<?php echo HTMLHelper::_('form.token'); ?>
</form>
	<?php
};
?>
<?php if (!empty($mailsubSubscribed)) : ?>
<details class="mod-mailsub-done">
	<summary><?php echo Text::_('MOD_MAILSUB_SUBSCRIBED'); ?></summary>
	<?php $form(); ?>
</details>
<?php else : ?>
	<?php $form(); ?>
<?php endif; ?>
