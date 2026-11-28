<?php

/**
 * @package     Compact Media Cleaner
 * @subpackage  com_mediacleaner
 */

namespace Joomla\Component\Mediacleaner\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\Utilities\ArrayHelper;

/**
 * Controller for the "files" view; handles the manual rescan action and
 * moving selected (unlinked) files to quarantine.
 */
class FilesController extends BaseController
{
    /**
     * Trigger a fresh filesystem scan and store the results in the database.
     *
     * @return  void
     */
    public function rescan()
    {
        $this->checkToken();

        /** @var \Joomla\Component\Mediacleaner\Administrator\Model\FilesModel $model */
        $model = $this->getModel('Files');

        try {
            $result = $model->rescan();

            $this->setMessage(
                Text::sprintf(
                    'COM_MEDIACLEANER_RESCAN_DONE',
                    $result['count'],
                    number_format($result['sizeKB'], 1, ',', '.')
                )
            );
        } catch (\Exception $e) {
            $this->setMessage($e->getMessage(), 'error');
        }

        // v2.9.5: started from the Verkleinen tab - go back there.
        $view = $this->input->getCmd('return_view', '') === 'compress' ? 'compress' : 'files';

        $this->setRedirect(Route::_('index.php?option=com_mediacleaner&view=' . $view, false));
    }

    /**
     * One step of a scan, answered as JSON (v2.8.3) - called repeatedly
     * by the script at the bottom of tmpl/files/default.php until the
     * answer says "done". See ScanJob for how and why a scan is split
     * up; rescan() above stays as the single-request fallback.
     *
     * POST: scan_id ('' to begin a new scan), budget (seconds of work to
     * aim for), plus the form token.
     *
     * Answers {"error": "..."} when the scan cannot proceed, otherwise
     * ScanJob::run()'s status: done, scanId, phase, percent, label,
     * count, sizeKB (and busy = true when an earlier request for the
     * same scan is still being worked on).
     *
     * @return  void
     */
    public function scanStep()
    {
        $app = Factory::getApplication();

        try {
            if (!Session::checkToken('post')) {
                // The page's form token belongs to an earlier session
                // (e.g. logged in again in another tab). "Verder gaan"
                // would be refused again and again - tell the page to
                // offer a reload instead (see the scan script in
                // tmpl/files/default.php).
                $payload = ['error' => Text::_('JINVALID_TOKEN'), 'reload' => true];
            } else {
                /** @var \Joomla\Component\Mediacleaner\Administrator\Model\FilesModel $model */
                $model   = $this->getModel('Files');
                $payload = $model->rescanStep($this->input->getCmd('scan_id', ''), $this->input->getInt('budget', 8));

                if (!empty($payload['done'])) {
                    // The page reloads itself once it sees "done"; this is
                    // the usual "Scan voltooid" notice waiting for it there.
                    $app->enqueueMessage(
                        Text::sprintf(
                            'COM_MEDIACLEANER_RESCAN_DONE',
                            $payload['count'],
                            number_format($payload['sizeKB'], 1, ',', '.')
                        )
                    );

                    $app->getSession()->set('application.queue', $app->getMessageQueue());
                }
            }
        } catch (\Throwable $e) {
            $payload = ['error' => $e->getMessage()];
        }

        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->setHeader('Cache-Control', 'no-store', true);
        $app->sendHeaders();

        echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);

        $app->close();
    }

    /**
     * Resolves which file ids a bulk action ("Actie voor geselecteerde
     * items") in admin/tmpl/files/default.php should act on - either the
     * checkbox-selected ids on the current page (`cid[]`, the original,
     * still-default behaviour), or, when the "Selecteer alle N over alle
     * pagina's" toggle was used, every id matching the current
     * filter_linked + extension_hint combination, resolved fresh here
     * server-side (see FilesModel::getIdsForFilter()) rather than trusting
     * a giant submitted id list.
     *
     * @param   boolean  $excludeProtected  Passed straight through to
     *                                      getIdsForFilter() for the
     *                                      "select all matching" case -
     *                                      true for delete(), false for
     *                                      ignore()/unignore().
     *
     * @return  array  ['ids' => int[], 'filterBased' => bool]  filterBased
     *                 tells the caller whether an empty result means
     *                 "nothing was checked" or "everything matching was
     *                 protected" - the two need different messages.
     */
    private function resolveBulkIds($excludeProtected)
    {
        if (!$this->input->getInt('select_all_matching', 0)) {
            return [
                'ids'         => ArrayHelper::toInteger($this->input->get('cid', [], 'array')),
                'filterBased' => false,
            ];
        }

        $filterLinked      = $this->input->getWord('filter_linked', 'all');
        $extensionHint     = $this->input->getString('extension_hint', '');
        $systemAssetFilter = $this->input->getCmd('system_asset_filter', '');

        if (!in_array($filterLinked, ['all', 'linked', 'unlinked', 'ignored'], true)) {
            $filterLinked = 'all';
        }

        if (!in_array($systemAssetFilter, ['', 'system', 'other'], true)) {
            $systemAssetFilter = '';
        }

        // v2.9.6: the hidden search/file_type fields carry the filter
        // that is actually APPLIED to the list on screen - never the
        // text still being typed in the search box - so "alle N over
        // alle pagina's" acts on exactly the files that were shown.
        $search   = trim($this->input->getString('search', ''));
        $fileType = \Joomla\Component\Mediacleaner\Administrator\Model\FilesModel::normaliseFileType($this->input->getString('file_type', ''));

        /** @var \Joomla\Component\Mediacleaner\Administrator\Model\FilesModel $model */
        $model = $this->getModel('Files');

        return [
            'ids'         => $model->getIdsForFilter($filterLinked, $extensionHint, $excludeProtected, $systemAssetFilter, $search, $fileType),
            'filterBased' => true,
        ];
    }

    /**
     * Move the selected files to the quarantine folder, so they can be
     * reviewed and restored later instead of being deleted outright.
     *
     * @return  void
     */
    public function delete()
    {
        $this->checkToken();

        $resolved     = $this->resolveBulkIds(true);
        $ids          = $resolved['ids'];

        /** @var \Joomla\Component\Mediacleaner\Administrator\Model\FilesModel $model */
        $model = $this->getModel('Files');

        try {
            $result = $model->quarantine($ids);

            if ($result['moved'] > 0) {
                $this->setMessage(Text::sprintf('COM_MEDIACLEANER_QUARANTINE_DONE', $result['moved']));
            }

            if ($result['errors'] > 0) {
                $this->setMessage(
                    Text::sprintf('COM_MEDIACLEANER_QUARANTINE_ERRORS', $result['errors']),
                    'warning'
                );
            }

            if ($result['moved'] === 0 && $result['errors'] === 0) {
                // v2.7.5: "select all matching" resolving to zero ids
                // almost always means every matching file belongs to a
                // still-active extension and got excluded by the delete
                // protection - a different, more informative message than
                // the checkbox case, where it simply means nothing was
                // ticked.
                $this->setMessage(
                    Text::_($resolved['filterBased'] ? 'COM_MEDIACLEANER_DELETE_ALL_MATCHING_NONE_DELETABLE' : 'COM_MEDIACLEANER_QUARANTINE_NONE_SELECTED'),
                    'warning'
                );
            }
        } catch (\Exception $e) {
            $this->setMessage($e->getMessage(), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_mediacleaner&view=files', false));
    }

    /**
     * Mark the selected file(s) as "ignored", hiding them from the overview
     * by default without moving or deleting anything.
     *
     * @return  void
     */
    public function ignore()
    {
        $this->checkToken();

        $ids = $this->resolveBulkIds(false)['ids'];

        /** @var \Joomla\Component\Mediacleaner\Administrator\Model\FilesModel $model */
        $model = $this->getModel('Files');

        try {
            $count = $model->setIgnored($ids, true);

            if ($count > 0) {
                $this->setMessage(Text::sprintf('COM_MEDIACLEANER_IGNORE_DONE', $count));
            } else {
                $this->setMessage(Text::_('COM_MEDIACLEANER_QUARANTINE_NONE_SELECTED'), 'warning');
            }
        } catch (\Exception $e) {
            $this->setMessage($e->getMessage(), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_mediacleaner&view=files', false));
    }

    /**
     * Undo "ignored" for the selected file(s), so they appear in the
     * overview again by default.
     *
     * @return  void
     */
    public function unignore()
    {
        $this->checkToken();

        $ids = $this->resolveBulkIds(false)['ids'];

        /** @var \Joomla\Component\Mediacleaner\Administrator\Model\FilesModel $model */
        $model = $this->getModel('Files');

        try {
            $count = $model->setIgnored($ids, false);

            if ($count > 0) {
                $this->setMessage(Text::sprintf('COM_MEDIACLEANER_UNIGNORE_DONE', $count));
            } else {
                $this->setMessage(Text::_('COM_MEDIACLEANER_QUARANTINE_NONE_SELECTED'), 'warning');
            }
        } catch (\Exception $e) {
            $this->setMessage($e->getMessage(), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_mediacleaner&view=files', false));
    }

    /**
     * "Zet systeembestanden apart": ignores every file matching the
     * request's `filter_linked` that FilesModel::getSystemAssetFileCount()
     * would count - one click for the whole heuristic-flagged set, see
     * FilesModel::ignoreSystemAssetFiles()'s docblock for what that is
     * and why it's ignore-only.
     *
     * @return  void
     */
    public function ignoreSystemAssets()
    {
        $this->checkToken();

        $filterLinked = $this->input->getWord('filter_linked', 'unlinked');

        if (!in_array($filterLinked, ['all', 'linked', 'unlinked', 'ignored'], true)) {
            $filterLinked = 'unlinked';
        }

        /** @var \Joomla\Component\Mediacleaner\Administrator\Model\FilesModel $model */
        $model = $this->getModel('Files');

        try {
            $count = $model->ignoreSystemAssetFiles($filterLinked);

            if ($count > 0) {
                $this->setMessage(Text::sprintf('COM_MEDIACLEANER_IGNORE_SYSTEM_ASSETS_DONE', $count));
            } else {
                $this->setMessage(Text::_('COM_MEDIACLEANER_IGNORE_SYSTEM_ASSETS_NONE'), 'warning');
            }
        } catch (\Exception $e) {
            $this->setMessage($e->getMessage(), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_mediacleaner&view=files&filter_linked=' . $filterLinked, false));
    }
}
