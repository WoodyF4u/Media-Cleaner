<?php

/**
 * @package     Compact Media Cleaner
 * @subpackage  com_mediacleaner
 */

namespace Joomla\Component\Mediacleaner\Administrator\Service;

defined('_JEXEC') or die;

use Joomla\CMS\Cache\Cache;
use Joomla\CMS\Event\Cache\AfterPurgeEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

/**
 * Empties Joomla's cache (v2.9.8), for when database references were
 * changed directly: Joomla does not notice that by itself, so cached
 * pages and modules would keep asking for a file that is no longer there.
 *
 * Does the same as System > Clear Cache > Delete All, including the
 * onAfterPurge event that other cache extensions may act on.
 */
class CacheCleaner
{
    /**
     * Never stops the work it is part of: when it fails, the person gets
     * a message to do it by hand.
     *
     * @return  boolean
     */
    public static function clean()
    {
        $app = Factory::getApplication();

        try {
            // Also when caching is switched off now: old entries would
            // come back when it is switched on again.
            $ok = Cache::getInstance('', [
                'defaultgroup' => '',
                'storage'      => $app->get('cache_handler', ''),
                'caching'      => true,
                'cachebase'    => $app->get('cache_path', JPATH_CACHE),
            ])->clean('');

            $app->getDispatcher()->dispatch('onAfterPurge', new AfterPurgeEvent('onAfterPurge', ['subject' => '']));
        } catch (\Throwable $e) {
            $ok = false;
        }

        if (!$ok) {
            $app->enqueueMessage(Text::_('COM_MEDIACLEANER_CACHE_NOT_CLEARED'), 'warning');
        }

        return (bool) $ok;
    }
}
