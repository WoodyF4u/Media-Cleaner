<?php

/**
 * @package     Compact Media Cleaner
 * @subpackage  com_mediacleaner
 */

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

/** @var \Joomla\Component\Mediacleaner\Administrator\View\Files\HtmlView $this */

// Plain inline SVG (currentColor stroke) instead of the Unicode
// wastebasket character (&#128465;) - v2.3.7 fix, same root cause as
// Quarantine/default.php: that glyph can render via the browser's
// colour-emoji fallback font, ignoring this button's `color: #fff` CSS
// entirely. See that file's $purgeIcon for the fuller explanation.
$purgeIcon = '<svg viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
    . '<path d="M3 4.6h10M6.3 4.6V3.2a1 1 0 0 1 1-1h1.4a1 1 0 0 1 1 1v1.4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/>'
    . '<path d="M4.4 4.6 5 13a1 1 0 0 0 1 .9h4a1 1 0 0 0 1-.9l.6-8.4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/>'
    . '<path d="M6.6 7.2v4M9.4 7.2v4" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/>'
    . '</svg>';

/**
 * Build a sortable column header link. Always includes the current filter
 * state explicitly, so switching sort column never resets the active
 * "linked" filter.
 *
 * @param   string  $column  Internal column key (size, type, name, path, linked).
 * @param   string  $label   Translated label to show.
 *
 * @return  string
 */
$sortHeader = function (string $column, string $label) {
    $newDir = ($this->listOrder === $column && $this->listDirn === 'ASC') ? 'DESC' : 'ASC';
    $url    = Route::_(
        'index.php?option=com_mediacleaner&view=files'
        . '&filter_order=' . $column
        . '&filter_order_Dir=' . $newDir
        . '&filter_linked=' . $this->filterLinked
        . '&limitstart=0',
        false
    );
    $active = $this->listOrder === $column;
    $icon   = '<span class="mc-sort-icon' . ($active ? ' mc-sort-icon-active' : '') . '">'
        . ($active && $this->listDirn === 'ASC' ? '&#9650;' : '&#9660;')
        . '</span>';

    return '<a href="' . htmlspecialchars($url) . '" class="mc-sort-link' . ($active ? ' mc-sort-active' : '') . '">'
        . htmlspecialchars($label) . ' ' . $icon . '</a>';
};

/**
 * Build one "linked" filter link (Alle media / Gekoppelde media /
 * Niet-gekoppelde media / Genegeerde media). Always forces the sort back
 * to "size, largest first" so each view starts out sorted the same,
 * useful way, regardless of what sort order was active before switching.
 *
 * v2.3.6: "Genegeerde media" used to be a separate on/off toggle layered
 * on top of these three (any of them could have ignored files mixed in
 * or not) - Wouter pointed out that visually and conceptually it reads
 * as a fifth, equally-weighted bucket ("show me this particular set"),
 * not a modifier on the other three, so it's now just a fourth value
 * this same function handles ('ignored' -> every ignored file,
 * regardless of linked status - see FilesModel::getItems()).
 *
 * @param   string   $value  'all', 'linked', 'unlinked' or 'ignored'.
 * @param   string   $label  Translated label to show.
 * @param   integer  $count  Number of files this button would show.
 *
 * @return  string
 */
$filterLink = function (string $value, string $label, int $count) {
    $url = Route::_(
        'index.php?option=com_mediacleaner&view=files'
        . '&filter_linked=' . $value
        . '&filter_order=size'
        . '&filter_order_Dir=DESC'
        . '&limitstart=0',
        false
    );
    $active = $this->filterLinked === $value;

    return '<a href="' . htmlspecialchars($url) . '" class="mc-filter-link' . ($active ? ' mc-filter-active' : '') . '">'
        . htmlspecialchars($label) . ' <span class="mc-filter-count">(' . $count . ')</span></a>';
};

$videoExtensions = ['mp4', 'webm', 'ogv'];
$audioExtensions = ['mp3', 'wav', 'm4a', 'aac', 'ogg'];

// Whether the currently displayed list contains at least one unlinked file -
// determines whether the selection column, bulk action bar and per-row
// delete icon are shown at all (independent of which filter is active).
// v2.2.0: switched from scanning $this->items (now just the current page,
// since pagination was added) to the library-wide $this->unlinkedCount,
// so the bulk-action UI stays consistently visible across every page of
// a filter, not just pages that happen to contain an unlinked file.
$hasUnlinkedInList = $this->unlinkedCount > 0;

/**
 * Build the badge markup shown in the thumbnail cell for file types that
 * can't be rendered as a real <img> thumbnail (video, audio, pdf, tiff).
 *
 * @param   string  $type  Lowercase file extension.
 *
 * @return  string|null  HTML for the badge, or null if a real thumbnail should be used instead.
 */
$badge = function (string $type) use ($videoExtensions, $audioExtensions) {
    if (in_array($type, $videoExtensions, true)) {
        return '<span class="mc-badge mc-badge-video">' . Text::_('COM_MEDIACLEANER_BADGE_VIDEO') . '</span>';
    }

    if (in_array($type, $audioExtensions, true)) {
        return '<span class="mc-badge mc-badge-audio">' . Text::_('COM_MEDIACLEANER_BADGE_AUDIO') . '</span>';
    }

    if ($type === 'pdf') {
        return '<span class="mc-badge mc-badge-pdf">' . Text::_('COM_MEDIACLEANER_BADGE_PDF') . '</span>';
    }

    if ($type === 'tif' || $type === 'tiff') {
        return '<span class="mc-badge mc-badge-doc">' . Text::_('COM_MEDIACLEANER_BADGE_TIFF') . '</span>';
    }

    return null;
};

/**
 * Translate a reference "type" code into a readable label for the deep-link
 * lines shown under the file name on the "Gekoppelde media" view.
 *
 * @param   string  $type
 *
 * @return  string
 */
$refTypeLabel = function (string $type) {
    $labels = [
        'article'    => Text::_('COM_MEDIACLEANER_REF_ARTICLE'),
        'module'     => Text::_('COM_MEDIACLEANER_REF_MODULE'),
        'menu'       => Text::_('COM_MEDIACLEANER_REF_MENU'),
        'category'   => Text::_('COM_MEDIACLEANER_REF_CATEGORY'),
        'contact'    => Text::_('COM_MEDIACLEANER_REF_CONTACT'),
        'banner'     => Text::_('COM_MEDIACLEANER_REF_BANNER'),
        'field'      => Text::_('COM_MEDIACLEANER_REF_FIELD'),
        'icagenda'   => Text::_('COM_MEDIACLEANER_REF_ICAGENDA'),
        'jdownloads' => Text::_('COM_MEDIACLEANER_REF_JDOWNLOADS'),
        'bagallery'  => Text::_('COM_MEDIACLEANER_REF_BAGALLERY'),
    ];

    return $labels[$type] ?? ucfirst($type);
};

/**
 * Build one "extensie filter" link for the dropdown-replacement bar
 * under the four main tabs (v2.7.5) - re-uses the exact same URL
 * pattern as $filterLink() (full page reload, no JS-driven filtering),
 * just varying `extension_hint` instead of `filter_linked`.
 *
 * @return  string
 */
$extensionFilterOptions = function () {
    $options = '<option value=""' . ($this->extensionHint === '' ? ' selected' : '') . '>'
        . htmlspecialchars(Text::_('COM_MEDIACLEANER_EXTENSION_FILTER_ALL')) . '</option>';

    foreach ($this->extensionFilterCounts as $hint) {
        $options .= '<option value="' . htmlspecialchars($hint['name']) . '"'
            . ($this->extensionHint === $hint['name'] ? ' selected' : '') . '>'
            . htmlspecialchars($hint['name']) . ' (' . (int) $hint['count'] . ')</option>';
    }

    return $options;
};

/**
 * v2.9.6: options for the "Bestandssoort" dropdown - one line per kind
 * (Afbeeldingen, Video, ...) plus, per kind, its individual extensions
 * as an optgroup. Every kind is always listed (also with 0), so the
 * chosen value can never vanish from the list and leave the user
 * looking at an unexplained empty table.
 *
 * @return  string
 */
$fileTypeOptions = function () {
    $kindLabels = [
        'image'    => Text::_('COM_MEDIACLEANER_FILE_TYPE_IMAGE'),
        'video'    => Text::_('COM_MEDIACLEANER_FILE_TYPE_VIDEO'),
        'audio'    => Text::_('COM_MEDIACLEANER_FILE_TYPE_AUDIO'),
        'document' => Text::_('COM_MEDIACLEANER_FILE_TYPE_DOCUMENT'),
    ];
    $groups = $this->fileTypeCounts['groups'] ?? [];
    $exts   = $this->fileTypeCounts['extensions'] ?? [];
    $total  = array_sum($groups);

    $options = '<option value=""' . ($this->fileType === '' ? ' selected' : '') . '>'
        . htmlspecialchars(Text::_('COM_MEDIACLEANER_FILE_TYPE_ALL')) . ' (' . (int) $total . ')</option>';

    foreach ($kindLabels as $kind => $label) {
        $options .= '<option value="' . $kind . '"' . ($this->fileType === $kind ? ' selected' : '') . '>'
            . htmlspecialchars($label) . ' (' . (int) ($groups[$kind] ?? 0) . ')</option>';
    }

    foreach ($kindLabels as $kind => $label) {
        $inKind = array_intersect_key($exts, array_flip(\Joomla\Component\Mediacleaner\Administrator\Model\FilesModel::FILE_TYPE_GROUPS[$kind]));
        $chosen = strpos($this->fileType, 'ext:') === 0 ? substr($this->fileType, 4) : '';

        // Keep a chosen extension selectable even when it has 0 files now.
        if ($chosen !== '' && !isset($inKind[$chosen]) && in_array($chosen, \Joomla\Component\Mediacleaner\Administrator\Model\FilesModel::FILE_TYPE_GROUPS[$kind], true)) {
            $inKind[$chosen] = 0;
        }

        if (empty($inKind)) {
            continue;
        }

        ksort($inKind);
        $options .= '<optgroup label="' . htmlspecialchars($label) . '">';

        foreach ($inKind as $ext => $count) {
            $value    = 'ext:' . $ext;
            $options .= '<option value="' . htmlspecialchars($value) . '"' . ($this->fileType === $value ? ' selected' : '') . '>'
                . '.' . htmlspecialchars($ext) . ' (' . (int) $count . ')</option>';
        }

        $options .= '</optgroup>';
    }

    return $options;
};

$filterBaseUrl = Route::_('index.php?option=com_mediacleaner&view=files&filter_linked=' . $this->filterLinked . '&limitstart=0', false);

?>
<form action="<?php echo Route::_('index.php?option=com_mediacleaner&view=files'); ?>" method="post" name="adminForm" id="adminForm">

<div class="com-mediacleaner-files">
    <div id="mc-rescan-overlay-slot"></div>

    <h2 class="mc-page-title">Compact Media Cleaner</h2>

    <?php echo \Joomla\Component\Mediacleaner\Administrator\Helper\TabsHelper::render('files'); ?>

    <?php if ($this->hideContentForRescan) : ?>
        <?php // The actual "Scan wordt opnieuw uitgevoerd..." bar is
              // rendered by the existing JS below, into
              // #mc-rescan-overlay-slot just above this - same mechanism
              // already used for the manual button and the
              // Options-return flow, so it looks identical in every
              // case. Nothing else needs to go here; this branch's whole
              // job is to skip rendering the summary/filters/table
              // further down while they're guaranteed to be stale. ?>
        <noscript>
            <p class="mc-summary"><?php echo Text::_('COM_MEDIACLEANER_RESCAN_IN_PROGRESS'); ?></p>
        </noscript>
    <?php else : ?>
    <div class="mc-summary-row">
        <p class="mc-summary">
            <?php if ($this->lastScan) : ?>
                <?php echo Text::sprintf('COM_MEDIACLEANER_SUMMARY', (int) $this->totalCount, number_format($this->totalSizeKB, 1, ',', '.')); ?>
                &nbsp;&mdash;&nbsp;
                <?php echo Text::sprintf('COM_MEDIACLEANER_LAST_SCAN', HTMLHelper::_('date', $this->lastScan, Text::_('DATE_FORMAT_LC5'))); ?>
                <?php if ($this->unlinkedCount > 0) : ?>
                    &nbsp;&mdash;&nbsp;
                    <span class="mc-unlinked-hint">
                        <?php echo Text::sprintf('COM_MEDIACLEANER_UNLINKED_HINT', $this->unlinkedCount); ?>
                    </span>
                <?php endif; ?>
            <?php else : ?>
                <?php echo Text::_('COM_MEDIACLEANER_NEVER_SCANNED'); ?>
            <?php endif; ?>
        </p>

        <?php if ($this->componentVersion !== '') : ?>
            <span class="mc-version-label">Compact Media Cleaner &middot; v<?php echo htmlspecialchars($this->componentVersion); ?></span>
        <?php endif; ?>
    </div>

    <?php if ($this->lastScan) : ?>
        <div class="mc-filters">
            <?php echo $filterLink('all', Text::_('COM_MEDIACLEANER_FILTER_ALL'), $this->filterCounts['all']); ?>
            <?php echo $filterLink('linked', Text::_('COM_MEDIACLEANER_FILTER_LINKED'), $this->filterCounts['linked']); ?>
            <?php echo $filterLink('unlinked', Text::_('COM_MEDIACLEANER_FILTER_UNLINKED'), $this->filterCounts['unlinked']); ?>
            <?php echo $filterLink('ignored', Text::_('COM_MEDIACLEANER_SHOW_IGNORED'), $this->filterCounts['ignored']); ?>
            <a href="<?php echo htmlspecialchars(Route::_('index.php?option=com_mediacleaner&view=quarantine', false)); ?>" class="mc-filter-link mc-quarantine-link">
                <?php echo Text::_('COM_MEDIACLEANER_SHOW_QUARANTINE'); ?> <span class="mc-filter-count">(<?php echo (int) $this->quarantineCount; ?>)</span> <span aria-hidden="true">&#8599;</span>
            </a>
            <a href="<?php echo htmlspecialchars(Route::_('index.php?option=com_mediacleaner&view=duplicates', false)); ?>" class="mc-filter-link mc-quarantine-link">
                <?php echo Text::_('COM_MEDIACLEANER_SHOW_DUPLICATES'); ?> <span aria-hidden="true">&#8599;</span>
            </a>
            <?php if ($this->pagination) : ?>
                <span class="mc-limitbox"><?php echo $this->pagination->getLimitBox(); ?></span>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($this->lastScan) : ?>
        <div class="mc-actions-bar mc-search-bar">
            <label for="mc-search-input" class="mc-bulk-label"><?php echo Text::_('COM_MEDIACLEANER_SEARCH_LABEL'); ?></label>
            <input type="search" id="mc-search-input" class="mc-search-input" value="<?php echo htmlspecialchars($this->search); ?>"
                   placeholder="<?php echo htmlspecialchars(Text::_('COM_MEDIACLEANER_SEARCH_PLACEHOLDER')); ?>" maxlength="100" autocomplete="off">
            <button type="button" id="mc-search-apply" class="mc-btn mc-btn-search"><?php echo Text::_('COM_MEDIACLEANER_SEARCH_BUTTON'); ?></button>
            <?php if ($this->search !== '' || $this->fileType !== '') : ?>
                <a href="<?php echo htmlspecialchars($filterBaseUrl . '&search=&file_type='); ?>" class="mc-search-clear"><?php echo Text::_('COM_MEDIACLEANER_SEARCH_CLEAR'); ?></a>
            <?php endif; ?>

            <label for="mc-file-type-select" class="mc-bulk-label mc-file-type-label"><?php echo Text::_('COM_MEDIACLEANER_FILE_TYPE_LABEL'); ?></label>
            <select id="mc-file-type-select" class="mc-bulk-select">
                <?php echo $fileTypeOptions(); ?>
            </select>
        </div>
    <?php endif; ?>

    <?php if ($this->lastScan && !empty($this->extensionFilterCounts)) : ?>
        <div class="mc-actions-bar mc-extension-filter-bar">
            <label for="mc-extension-filter-select" class="mc-bulk-label">
                <?php echo Text::_('COM_MEDIACLEANER_EXTENSION_FILTER_LABEL'); ?>
            </label>
            <select id="mc-extension-filter-select" class="mc-bulk-select">
                <?php echo $extensionFilterOptions(); ?>
            </select>
        </div>
    <?php endif; ?>

    <?php if ($this->lastScan && in_array($this->filterLinked, ['ignored', 'unlinked'], true)) : ?>
        <div class="mc-actions-bar mc-extension-filter-bar">
            <label for="mc-system-asset-filter-select" class="mc-bulk-label">
                <?php echo Text::_('COM_MEDIACLEANER_SYSTEM_ASSET_FILTER_LABEL'); ?>
            </label>
            <select id="mc-system-asset-filter-select" class="mc-bulk-select">
                <option value="" <?php echo $this->systemAssetFilter === '' ? 'selected' : ''; ?>>
                    <?php echo Text::_('COM_MEDIACLEANER_SYSTEM_ASSET_FILTER_ALL'); ?>
                </option>
                <option value="system" <?php echo $this->systemAssetFilter === 'system' ? 'selected' : ''; ?>>
                    <?php echo Text::_('COM_MEDIACLEANER_SYSTEM_ASSET_FILTER_SYSTEM'); ?>
                </option>
                <option value="other" <?php echo $this->systemAssetFilter === 'other' ? 'selected' : ''; ?>>
                    <?php echo Text::_('COM_MEDIACLEANER_SYSTEM_ASSET_FILTER_OTHER'); ?>
                </option>
            </select>
        </div>
    <?php endif; ?>

    <?php if ($this->lastScan && $this->systemAssetFileCount > 0) : ?>
        <div class="mc-actions-bar">
            <?php // v2.9.6: this used to be its own <form> nested inside
                  // adminForm. Browsers ignore a nested <form> tag but DO
                  // honour its </form>, which closed adminForm right here -
                  // so the checkboxes, task field and limitstart further
                  // down fell outside it (bulk actions and paging broke on
                  // Niet-gekoppeld whenever this bar was shown) and the
                  // confirm question never appeared. Now a plain button
                  // that submits adminForm itself, see the script below. ?>
            <?php echo Text::sprintf('COM_MEDIACLEANER_SYSTEM_ASSET_BAR_LABEL', (int) $this->systemAssetFileCount); ?>
            <button type="button" class="mc-btn mc-btn-bulk-ignore" id="mc-system-asset-apply-btn"
                    data-confirm="<?php echo htmlspecialchars(Text::sprintf('COM_MEDIACLEANER_CONFIRM_SYSTEM_ASSET_IGNORE', (int) $this->systemAssetFileCount)); ?>">
                <?php echo Text::_('COM_MEDIACLEANER_SYSTEM_ASSET_BAR_BUTTON'); ?>
            </button>
        </div>
    <?php endif; ?>

    <?php if ($this->lastScan && $hasUnlinkedInList) : ?>
        <div class="mc-actions-bar">
            <label for="mc-f-bulk-select" class="mc-bulk-label"><?php echo Text::_('COM_MEDIACLEANER_BULK_ACTION_LABEL'); ?></label>
            <select id="mc-f-bulk-select" class="mc-bulk-select">
                <option value="files.ignore"><?php echo Text::_('COM_MEDIACLEANER_IGNORE'); ?></option>
                <option value="files.delete"><?php echo Text::_('COM_MEDIACLEANER_DELETE'); ?></option>
                <option value="files.unignore"><?php echo Text::_('COM_MEDIACLEANER_UNIGNORE'); ?></option>
            </select>
            <button type="button" id="mc-f-bulk-apply" class="mc-btn mc-btn-purge" disabled>
                <?php echo Text::_('COM_MEDIACLEANER_BULK_APPLY'); ?>
            </button>
            <span class="mc-selected-count"><span id="mc-f-count">0</span> <?php echo Text::_('COM_MEDIACLEANER_SELECTED_SUFFIX'); ?></span>
            <?php if ($this->pagination && $this->pagination->pagesTotal > 1 && $this->totalCount > 0) : ?>
                <label class="mc-select-all-matching-label">
                    <input type="checkbox" id="mc-f-select-all-matching">
                    <?php echo Text::sprintf('COM_MEDIACLEANER_SELECT_ALL_MATCHING', (int) $this->totalCount); ?>
                </label>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (empty($this->items)) : ?>
        <div class="mc-empty">
            <?php echo Text::_($this->lastScan ? 'COM_MEDIACLEANER_NO_FILES' : 'COM_MEDIACLEANER_NEVER_SCANNED_HINT'); ?>
        </div>
    <?php else : ?>
        <table class="mc-table table table-striped">
            <thead>
                <tr>
                    <?php if ($hasUnlinkedInList) : ?>
                        <th style="width:26px;">
                            <input type="checkbox" id="mc-f-check-all" class="form-check-input">
                        </th>
                    <?php endif; ?>
                    <th><?php echo Text::_('COM_MEDIACLEANER_COL_THUMB'); ?></th>
                    <th><?php echo $sortHeader('name', Text::_('COM_MEDIACLEANER_COL_NAME')); ?></th>
                    <th style="white-space:nowrap;"><?php echo $sortHeader('size', Text::_('COM_MEDIACLEANER_COL_SIZE')); ?></th>
                    <th><?php echo $sortHeader('path', Text::_('COM_MEDIACLEANER_COL_LOCATION')); ?></th>
                    <th><?php echo $sortHeader('type', Text::_('COM_MEDIACLEANER_COL_TYPE')); ?></th>
                    <th>
                        <?php if ($this->filterLinked === 'all') : ?>
                            <?php echo $sortHeader('linked', Text::_('COM_MEDIACLEANER_COL_LINKED')); ?>
                        <?php else : ?>
                            <span class="mc-sort-disabled"><?php echo Text::_('COM_MEDIACLEANER_COL_LINKED'); ?></span>
                        <?php endif; ?>
                    </th>
                    <?php if ($hasUnlinkedInList) : ?>
                        <th style="width:190px;"><?php echo Text::_('COM_MEDIACLEANER_COL_ACTION'); ?></th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($this->items as $item) : ?>
                    <tr>
                        <?php if ($hasUnlinkedInList) : ?>
                            <td>
                                <?php if (!$item['linked']) : ?>
                                    <input
                                        type="checkbox"
                                        class="mc-f-checkbox form-check-input"
                                        name="cid[]"
                                        value="<?php echo (int) $item['id']; ?>"
                                        id="mc-f-cb-<?php echo (int) $item['id']; ?>"
                                    >
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                        <td class="mc-thumb-cell">
                            <?php $badgeHtml = $badge($item['type']); ?>
                            <?php if ($badgeHtml === null && empty($item['noPreview'])) : ?>
                                <img
                                    src="<?php echo htmlspecialchars($item['url']); ?>"
                                    alt="<?php echo htmlspecialchars($item['name']); ?>"
                                    loading="lazy"
                                    onerror="this.style.display='none';this.nextElementSibling.style.display='inline-flex';"
                                    onload="if (this.naturalWidth === 0) { this.style.display='none'; this.nextElementSibling.style.display='inline-flex'; }"
                                >
                                <span class="mc-badge-camera" aria-hidden="true">
                                    <svg viewBox="0 0 16 16" width="26" height="26" fill="currentColor" xmlns="http://www.w3.org/2000/svg">
                                        <path d="M6.002 5.5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0z"/>
                                        <path d="M2.002 1a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V3a2 2 0 0 0-2-2h-12zm12 1a1 1 0 0 1 1 1v6.5l-3.777-1.947a.5.5 0 0 0-.577.093l-3.71 3.71-2.66-1.772a.5.5 0 0 0-.63.062L1.002 12V3a1 1 0 0 1 1-1h12z"/>
                                    </svg>
                                </span>
                            <?php elseif ($badgeHtml === null) : ?>
                                <span class="mc-badge-camera mc-badge-camera-static" aria-hidden="true" style="display:inline-flex;">
                                    <svg viewBox="0 0 16 16" width="26" height="26" fill="currentColor" xmlns="http://www.w3.org/2000/svg">
                                        <path d="M6.002 5.5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0z"/>
                                        <path d="M2.002 1a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V3a2 2 0 0 0-2-2h-12zm12 1a1 1 0 0 1 1 1v6.5l-3.777-1.947a.5.5 0 0 0-.577.093l-3.71 3.71-2.66-1.772a.5.5 0 0 0-.63.062L1.002 12V3a1 1 0 0 1 1-1h12z"/>
                                    </svg>
                                </span>
                            <?php else : ?>
                                <?php echo $badgeHtml; ?>
                            <?php endif; ?>
                        </td>
                        <td class="mc-f-name-cell">
                            <a href="<?php echo htmlspecialchars($item['url']); ?>" target="_blank" rel="noopener">
                                <?php echo htmlspecialchars($item['name']); ?>
                            </a>
                            <?php if ($this->filterLinked === 'linked' && !empty($item['references'])) : ?>
                                <div class="mc-refs">
                                    <?php foreach ($item['references'] as $ref) : ?>
                                        <div class="mc-ref-line">
                                            &#8627; <?php echo htmlspecialchars($refTypeLabel($ref['type'])); ?>:
                                            <?php if (!empty($ref['url'])) : ?>
                                                <a
                                                    href="<?php echo htmlspecialchars(Route::_($ref['url'], false)); ?>"
                                                    target="_blank"
                                                    rel="noopener"
                                                ><?php echo htmlspecialchars($ref['title']); ?></a>
                                            <?php else : ?>
                                                <?php echo htmlspecialchars($ref['title']); ?>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td style="white-space:nowrap;"><?php echo number_format($item['sizeKB'], 1, ',', '.'); ?> KB</td>
                        <td class="mc-path">
                            <?php echo htmlspecialchars($item['path']); ?>
                            <?php if (($item['derivedStatus'] ?? null) === 'linked_original') : ?>
                                <div class="mc-derived-hint"><?php echo Text::sprintf('COM_MEDIACLEANER_DERIVED_LINKED_HINT', htmlspecialchars((string) $item['derivedFrom'])); ?></div>
                            <?php elseif (($item['derivedStatus'] ?? null) === 'unlinked_original') : ?>
                                <div class="mc-orphan-hint"><?php echo Text::sprintf('COM_MEDIACLEANER_DERIVED_UNLINKED_HINT', htmlspecialchars((string) $item['derivedFrom'])); ?></div>
                            <?php elseif (($item['derivedStatus'] ?? null) === 'inactive_source') : ?>
                                <div class="mc-orphan-hint"><?php echo Text::sprintf('COM_MEDIACLEANER_DERIVED_INACTIVE_HINT', htmlspecialchars((string) $item['derivedFrom'])); ?></div>
                            <?php elseif (($item['derivedStatus'] ?? null) === 'missing_original') : ?>
                                <div class="mc-orphan-hint"><?php echo Text::_('COM_MEDIACLEANER_DERIVED_MISSING_HINT'); ?></div>
                            <?php elseif (!empty($item['assetDirExtensionName'])) : ?>
                                <?php if (!empty($item['assetDirExtensionRemoved'])) : ?>
                                    <div class="mc-orphan-hint"><?php echo Text::sprintf('COM_MEDIACLEANER_ASSET_DIR_EXTENSION_REMOVED', htmlspecialchars($item['assetDirExtensionName'])); ?></div>
                                <?php else : ?>
                                    <div class="mc-orphan-hint"><?php echo Text::sprintf('COM_MEDIACLEANER_ASSET_DIR_POSSIBLE_EXTENSION', htmlspecialchars($item['assetDirExtensionName'])); ?></div>
                                <?php endif; ?>
                            <?php elseif (!empty($item['imagesDirExtensionName'])) : ?>
                                <?php if (!empty($item['imagesDirExtensionRemoved'])) : ?>
                                    <div class="mc-orphan-hint"><?php echo Text::sprintf('COM_MEDIACLEANER_IMAGES_DIR_EXTENSION_REMOVED', htmlspecialchars($item['imagesDirExtensionName'])); ?></div>
                                <?php else : ?>
                                    <div class="mc-orphan-hint"><?php echo Text::sprintf('COM_MEDIACLEANER_IMAGES_DIR_POSSIBLE_EXTENSION', htmlspecialchars($item['imagesDirExtensionName'])); ?></div>
                                <?php endif; ?>
                            <?php elseif (!$item['linked'] && !empty($item['possiblyOrphanedExtension'])) : ?>
                                <div class="mc-orphan-hint"><?php echo Text::_('COM_MEDIACLEANER_POSSIBLY_ORPHANED_EXTENSION'); ?></div>
                            <?php elseif (!$item['linked'] && !empty($item['isThumbsDir']) && $this->showThumbsDirHint) : ?>
                                <div class="mc-orphan-hint"><?php echo Text::_('COM_MEDIACLEANER_THUMBS_DIR_HINT'); ?></div>
                            <?php elseif (!$item['linked'] && !empty($item['isSystemAssetDir']) && empty($item['likelyManualUpload'])) : ?>
                                <div class="mc-orphan-hint"><?php echo Text::_('COM_MEDIACLEANER_SYSTEM_ASSET_HINT'); ?></div>
                            <?php elseif (!$item['linked'] && !empty($item['isSystemAssetDir']) && !empty($item['likelyManualUpload'])) : ?>
                                <div class="mc-orphan-hint"><?php echo Text::_('COM_MEDIACLEANER_SYSTEM_ASSET_MANUAL_HINT'); ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars(strtoupper($item['type'])); ?></td>
                        <td>
                            <?php if (($item['linkConfidence'] ?? 'none') === 'confirmed') : ?>
                                <span class="mc-badge mc-badge-linked"><?php echo Text::_('COM_MEDIACLEANER_LINKED_YES'); ?></span>
                            <?php elseif (($item['linkConfidence'] ?? 'none') === 'derived') : ?>
                                <span class="mc-badge mc-badge-derived" title="<?php echo htmlspecialchars(Text::_('COM_MEDIACLEANER_LINKED_DERIVED_HINT')); ?>"><?php echo Text::_('COM_MEDIACLEANER_LINKED_DERIVED'); ?></span>
                            <?php elseif (($item['linkConfidence'] ?? 'none') === 'probable') : ?>
                                <span class="mc-badge mc-badge-probable" title="<?php echo htmlspecialchars(Text::_('COM_MEDIACLEANER_LINKED_PROBABLE_HINT')); ?>"><?php echo Text::_('COM_MEDIACLEANER_LINKED_PROBABLE'); ?></span>
                            <?php else : ?>
                                <span class="mc-badge mc-badge-unlinked"><?php echo Text::_('COM_MEDIACLEANER_LINKED_NO'); ?></span>
                            <?php endif; ?>
                        </td>
                        <?php if ($hasUnlinkedInList) : ?>
                            <td>
                                <?php if (!$item['linked']) : ?>
                                    <div class="mc-action-group">
                                        <?php if ($item['ignored']) : ?>
                                            <a
                                                href="#"
                                                class="mc-ignore-btn mc-unignore-btn mc-f-row-unignore"
                                                data-id="<?php echo (int) $item['id']; ?>"
                                                title="<?php echo htmlspecialchars(Text::_('COM_MEDIACLEANER_UNIGNORE')); ?>"
                                            ><?php echo Text::_('COM_MEDIACLEANER_UNIGNORE'); ?></a>
                                        <?php else : ?>
                                            <a
                                                href="#"
                                                class="mc-ignore-btn mc-f-row-ignore"
                                                data-id="<?php echo (int) $item['id']; ?>"
                                                title="<?php echo htmlspecialchars(Text::_('COM_MEDIACLEANER_IGNORE')); ?>"
                                            ><?php echo Text::_('COM_MEDIACLEANER_IGNORE'); ?></a>
                                        <?php endif; ?>
                                        <a
                                            href="#"
                                            class="mc-row-icon mc-row-icon-purge mc-f-row-delete"
                                            data-id="<?php echo (int) $item['id']; ?>"
                                            title="<?php echo htmlspecialchars(Text::_('COM_MEDIACLEANER_DELETE')); ?>"
                                        ><?php echo $purgeIcon; ?></a>
                                    </div>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ($this->pagination && $this->pagination->total > 0) : ?>
            <div class="mc-pagination">
                <div class="mc-pagination-counter"><?php echo $this->pagination->getPagesCounter(); ?></div>
                <?php echo $this->pagination->getPagesLinks(); ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
    <?php endif; // hideContentForRescan ?>
</div>

<input type="hidden" name="task" id="mc-f-task" value="">
<input type="hidden" name="extension_hint" id="mc-f-extension-hint" value="<?php echo htmlspecialchars($this->extensionHint); ?>">
<input type="hidden" name="system_asset_filter" id="mc-f-system-asset-filter" value="<?php echo htmlspecialchars($this->systemAssetFilter); ?>">
<input type="hidden" name="search" value="<?php echo htmlspecialchars($this->search); ?>">
<input type="hidden" name="file_type" value="<?php echo htmlspecialchars($this->fileType); ?>">
<input type="hidden" name="filter_linked" value="<?php echo htmlspecialchars($this->filterLinked); ?>">
<input type="hidden" name="select_all_matching" id="mc-f-select-all-matching-field" value="0">
<input type="hidden" name="boxchecked" value="0">
<input type="hidden" name="limitstart" id="limitstart" value="<?php echo (int) $this->limitstart; ?>">
<?php echo HTMLHelper::_('form.token'); ?>
</form>

<?php if ($this->lastScan && !$this->hideContentForRescan) : ?>
    <script>
        (function () {
            var baseUrl = '<?php echo addslashes($filterBaseUrl); ?>';
            var input   = document.getElementById('mc-search-input');
            var button  = document.getElementById('mc-search-apply');
            var type    = document.getElementById('mc-file-type-select');

            function applySearch() {
                window.location = baseUrl + '&search=' + encodeURIComponent(input.value.trim());
            }

            if (input && button) {
                button.addEventListener('click', applySearch);

                // Enter must not submit adminForm (that form also carries
                // bulk-action fields) - it only applies the search.
                input.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        applySearch();
                    }
                });

                // The x in a type="search" box clears it; when a search
                // was active, show the full list again straight away.
                input.addEventListener('search', function () {
                    if (input.value === '' && <?php echo $this->search !== '' ? 'true' : 'false'; ?>) {
                        applySearch();
                    }
                });
            }

            if (type) {
                type.addEventListener('change', function () {
                    window.location = baseUrl + '&file_type=' + encodeURIComponent(type.value);
                });
            }

            var sysBtn = document.getElementById('mc-system-asset-apply-btn');

            if (sysBtn) {
                sysBtn.addEventListener('click', function () {
                    if (!confirm(sysBtn.getAttribute('data-confirm'))) {
                        return;
                    }

                    var form = document.getElementById('adminForm');
                    document.getElementById('mc-f-task').value = 'files.ignoreSystemAssets';
                    form.submit();
                });
            }
        })();
    </script>
<?php endif; ?>

<?php if ($this->lastScan && !empty($this->extensionFilterCounts)) : ?>
    <script>
        (function () {
            var select = document.getElementById('mc-extension-filter-select');

            if (!select) {
                return;
            }

            select.addEventListener('change', function () {
                var url = '<?php echo addslashes(Route::_('index.php?option=com_mediacleaner&view=files&filter_linked=' . $this->filterLinked . '&limitstart=0', false)); ?>';
                window.location = url + '&extension_hint=' + encodeURIComponent(select.value);
            });
        })();
    </script>
<?php endif; ?>

<?php if ($this->lastScan && in_array($this->filterLinked, ['ignored', 'unlinked'], true)) : ?>
    <script>
        (function () {
            var select = document.getElementById('mc-system-asset-filter-select');

            if (!select) {
                return;
            }

            select.addEventListener('change', function () {
                var url = '<?php echo addslashes(Route::_('index.php?option=com_mediacleaner&view=files&filter_linked=' . $this->filterLinked . '&limitstart=0', false)); ?>';
                window.location = url + '&system_asset_filter=' + encodeURIComponent(select.value);
            });
        })();
    </script>
<?php endif; ?>

<?php if ($hasUnlinkedInList && !$this->hideContentForRescan) : ?>
    <script>
        (function () {
            var form        = document.getElementById('adminForm');
            var taskField   = document.getElementById('mc-f-task');
            var checkAll    = document.getElementById('mc-f-check-all');
            var checkboxes  = Array.prototype.slice.call(document.querySelectorAll('.mc-f-checkbox'));
            var bulkSelect  = document.getElementById('mc-f-bulk-select');
            var applyBtn    = document.getElementById('mc-f-bulk-apply');
            var countLabel  = document.getElementById('mc-f-count');
            var selectAllMatching      = document.getElementById('mc-f-select-all-matching');
            var selectAllMatchingField = document.getElementById('mc-f-select-all-matching-field');
            var totalMatchingCount     = <?php echo (int) $this->totalCount; ?>;

            var buttonClassByTask = {
                'files.delete':   'mc-btn-purge',
                'files.ignore':   'mc-btn-bulk-ignore',
                'files.unignore': 'mc-btn-bulk-unignore'
            };

            function updateButtonStyle() {
                Object.keys(buttonClassByTask).forEach(function (task) {
                    applyBtn.classList.remove(buttonClassByTask[task]);
                });
                applyBtn.classList.add(buttonClassByTask[bulkSelect.value] || 'mc-btn-purge');
            }

            function updateState() {
                if (selectAllMatching && selectAllMatching.checked) {
                    countLabel.textContent = totalMatchingCount;
                    applyBtn.disabled = totalMatchingCount === 0;
                    return;
                }

                var checked = checkboxes.filter(function (cb) { return cb.checked; }).length;
                countLabel.textContent = checked;
                applyBtn.disabled = checked === 0;
            }

            checkAll.addEventListener('change', function () {
                checkboxes.forEach(function (cb) { cb.checked = checkAll.checked; });
                updateState();
            });

            checkboxes.forEach(function (cb) {
                cb.addEventListener('change', updateState);
            });

            if (selectAllMatching) {
                selectAllMatching.addEventListener('change', function () {
                    var matching = selectAllMatching.checked;

                    // Per-row/select-all-on-page checkboxes become
                    // meaningless once every matching file (over every
                    // page) is the target - disable them so they can't
                    // be un-ticked to (seemingly) exclude one, and
                    // visibly check every one of them too, so the page
                    // actually looks fully selected rather than relying
                    // on the user to infer that from a disabled,
                    // unchecked row of boxes.
                    checkAll.checked  = matching;
                    checkAll.disabled = matching;
                    checkboxes.forEach(function (cb) {
                        cb.checked  = matching;
                        cb.disabled = matching;
                    });

                    updateState();
                });
            }

            bulkSelect.addEventListener('change', updateButtonStyle);

            applyBtn.addEventListener('click', function () {
                if (applyBtn.disabled) {
                    return;
                }

                var task    = bulkSelect.value;
                var matching = !!(selectAllMatching && selectAllMatching.checked);

                if (matching) {
                    var confirmKey = task === 'files.delete'
                        ? 'COM_MEDIACLEANER_CONFIRM_DELETE_ALL_MATCHING'
                        : (task === 'files.ignore' ? 'COM_MEDIACLEANER_CONFIRM_IGNORE_ALL_MATCHING' : 'COM_MEDIACLEANER_CONFIRM_UNIGNORE_ALL_MATCHING');

                    var confirmTexts = {
                        COM_MEDIACLEANER_CONFIRM_DELETE_ALL_MATCHING: '<?php echo addslashes(Text::_('COM_MEDIACLEANER_CONFIRM_DELETE_ALL_MATCHING')); ?>',
                        COM_MEDIACLEANER_CONFIRM_IGNORE_ALL_MATCHING: '<?php echo addslashes(Text::_('COM_MEDIACLEANER_CONFIRM_IGNORE_ALL_MATCHING')); ?>',
                        COM_MEDIACLEANER_CONFIRM_UNIGNORE_ALL_MATCHING: '<?php echo addslashes(Text::_('COM_MEDIACLEANER_CONFIRM_UNIGNORE_ALL_MATCHING')); ?>'
                    };

                    if (!confirm(confirmTexts[confirmKey].replace('%n', totalMatchingCount))) {
                        return;
                    }

                    selectAllMatchingField.value = '1';
                } else {
                    if (task === 'files.delete' && !confirm('<?php echo addslashes(Text::_('COM_MEDIACLEANER_CONFIRM_DELETE_SELECTED')); ?>')) {
                        return;
                    }

                    selectAllMatchingField.value = '0';
                }

                taskField.value = task;
                form.submit();
            });

            document.querySelectorAll('.mc-f-row-delete').forEach(function (link) {
                link.addEventListener('click', function (event) {
                    event.preventDefault();

                    if (!confirm('<?php echo addslashes(Text::_('COM_MEDIACLEANER_CONFIRM_DELETE_ONE')); ?>')) {
                        return;
                    }

                    checkboxes.forEach(function (cb) { cb.checked = (cb.value === link.dataset.id); });
                    taskField.value = 'files.delete';
                    form.submit();
                });
            });

            document.querySelectorAll('.mc-f-row-ignore').forEach(function (link) {
                link.addEventListener('click', function (event) {
                    event.preventDefault();

                    checkboxes.forEach(function (cb) { cb.checked = (cb.value === link.dataset.id); });
                    taskField.value = 'files.ignore';
                    form.submit();
                });
            });

            document.querySelectorAll('.mc-f-row-unignore').forEach(function (link) {
                link.addEventListener('click', function (event) {
                    event.preventDefault();

                    checkboxes.forEach(function (cb) { cb.checked = (cb.value === link.dataset.id); });
                    taskField.value = 'files.unignore';
                    form.submit();
                });
            });

            updateButtonStyle();
            updateState();
        })();
    </script>
<?php endif; ?>


<script>
    (function () {
        var slot = document.getElementById('mc-rescan-overlay-slot');
        var form = document.getElementById('adminForm');

        if (!slot || !form) {
            return;
        }

        // v2.8.3: a scan no longer happens in one long request. This
        // script asks the server for it one short step at a time (see
        // FilesController::scanStep() / ScanJob) and shows what the
        // server reports back - a real percentage and what it is
        // currently doing - instead of the old animation that merely
        // guessed at "about 20 seconds".
        var endpoint  = form.action;
        var tokenName = <?php echo json_encode(Session::getFormToken()); ?>;
        var text      = <?php echo json_encode([
            'starting' => Text::_('COM_MEDIACLEANER_RESCAN_IN_PROGRESS'),
            'retrying' => Text::_('COM_MEDIACLEANER_SCAN_RETRYING'),
            'failed'   => Text::_('COM_MEDIACLEANER_SCAN_FAILED'),
            'resume'   => Text::_('COM_MEDIACLEANER_SCAN_RESUME'),
            'network'  => Text::_('COM_MEDIACLEANER_SCAN_NO_RESPONSE'),
            'expired'  => Text::_('COM_MEDIACLEANER_SCAN_SESSION_EXPIRED'),
            'stale'    => Text::_('COM_MEDIACLEANER_SCAN_SESSION_STALE'),
            'login'    => Text::_('COM_MEDIACLEANER_SCAN_LOGIN_AGAIN'),
            'reload'   => Text::_('COM_MEDIACLEANER_SCAN_RELOAD_PAGE'),
        ]); ?>;

        var container = document.querySelector('.com-mediacleaner-files');
        var overlay   = null;
        var fill      = null;
        var label     = null;
        var resume    = null;
        var running   = false;
        var lastLabel = text.starting;

        // State of the scan in flight - kept outside runScan() so the
        // "Verder gaan" button can pick up exactly where it stopped.
        var scanId   = '';
        var budget   = 8;
        var failures = 0;
        var busy     = 0;
        var doneUrl  = '';

        // Set when the scan stopped because the login session is gone
        // (or no longer matches this page): the button below the bar
        // then reloads the page instead of continuing the scan, since
        // every further request would be refused the same way.
        var needsReload = false;

        function showOverlay() {
            if (!overlay) {
                overlay = document.createElement('div');
                overlay.id = 'mc-rescan-overlay';

                var track = document.createElement('div');
                track.className = 'mc-rescan-bar-track';

                fill = document.createElement('div');
                fill.className = 'mc-rescan-bar-fill';
                track.appendChild(fill);

                label = document.createElement('div');
                label.className = 'mc-rescan-label';

                resume = document.createElement('button');
                resume.type = 'button';
                resume.className = 'btn btn-sm btn-secondary mc-rescan-resume';
                resume.textContent = text.resume;
                resume.hidden = true;
                resume.addEventListener('click', function () {
                    if (running) {
                        return;
                    }

                    if (needsReload) {
                        // Without a valid session Joomla answers this
                        // URL with its own login screen. Reloading also
                        // fetches a fresh form token for the next scan.
                        window.location.href = doneUrl || window.location.href;

                        return;
                    }

                    running  = true;
                    failures = 0;
                    busy     = 0;
                    budget   = 2;

                    overlay.classList.remove('mc-rescan-failed');
                    resume.hidden = true;
                    label.textContent = lastLabel;

                    step();
                });

                overlay.appendChild(track);
                overlay.appendChild(label);
                overlay.appendChild(resume);
                slot.appendChild(overlay);
            }

            overlay.classList.remove('mc-rescan-failed');
            resume.hidden = true;
            resume.textContent = text.resume;
            needsReload = false;
            fill.style.width = '1%';
            label.textContent = text.starting;
            lastLabel = text.starting;

            // The list underneath is about to be replaced - dim it and
            // make it unclickable while the scan runs.
            if (container) {
                container.classList.add('mc-scanning');
            }
        }

        function showFailure(detail) {
            running = false;

            overlay.classList.add('mc-rescan-failed');
            label.textContent = text.failed + (detail ? ' ' + detail : '');
            resume.hidden = false;
        }

        // The scan stopped because of the login session, not the scan:
        // say so plainly and turn the button into "log in again" /
        // "reload the page" instead of "Verder gaan".
        function showSessionProblem(message, buttonText) {
            running     = false;
            needsReload = true;
            scanId      = '';

            overlay.classList.add('mc-rescan-failed');
            label.textContent  = message;
            resume.textContent = buttonText;
            resume.hidden      = false;
        }

        // When the Joomla backend session has expired, Joomla does not
        // send an error for an AJAX request: it answers with its complete
        // login page and HTTP 200. Recognised by the login form's own
        // fields (com_login, password field "passwd") - only ever checked
        // on a response that already failed to be the expected JSON.
        function isLoginPage(result) {
            if (!result) {
                return false;
            }

            if (result.url && /[?&]option=com_login\b/i.test(result.url)) {
                return true;
            }

            var body = String(result.text || '');

            return /name=["']?passwd["']?/i.test(body)
                || /name=["']?option["']?\s+value=["']?com_login["']?/i.test(body)
                || /value=["']?com_login["']?\s+name=["']?option["']?/i.test(body)
                || /id=["']?form-login["']?/i.test(body);
        }

        function describe(result) {
            if (!result || typeof result.status === 'undefined') {
                return text.network;
            }

            // Whatever the server sent instead of the expected answer,
            // reduced to a short readable snippet.
            var snippet = String(result.text || '')
                .replace(/<style[\s\S]*?<\/style>|<script[\s\S]*?<\/script>/gi, ' ')
                .replace(/<[^>]+>/g, ' ')
                .replace(/\s+/g, ' ')
                .trim()
                .slice(0, 240);

            return '(HTTP ' + result.status + (snippet ? ': ' + snippet : '') + ')';
        }

        function step() {
            var body = new FormData();

            body.append('option', 'com_mediacleaner');
            body.append('task', 'files.scanStep');
            body.append('scan_id', scanId);
            body.append('budget', String(budget));
            body.append(tokenName, '1');

            fetch(endpoint, {
                method: 'POST',
                body: body,
                credentials: 'same-origin',
                headers: {'X-Requested-With': 'XMLHttpRequest'}
            }).then(function (response) {
                return response.text().then(function (responseText) {
                    return {status: response.status, text: responseText, url: response.url || ''};
                });
            }).then(function (result) {
                var data = null;

                try {
                    data = JSON.parse(result.text);
                } catch (e) {
                    data = null;
                }

                if (!data && isLoginPage(result)) {
                    // Not a hiccup a retry would fix - stop right away
                    // instead of first retrying four times.
                    showSessionProblem(text.expired, text.login);

                    return;
                }

                if (data && data.error && data.reload) {
                    // The session exists but no longer matches this page
                    // (form token refused) - e.g. logged in again in
                    // another tab. Only a reload gives a valid token.
                    showSessionProblem(text.stale, text.reload);

                    return;
                }

                if (data && data.error) {
                    // The server itself explained what is wrong (no
                    // permission, work folder not writable, ...) -
                    // repeating the request would not change that, so
                    // "Verder gaan" starts a fresh scan from here.
                    scanId = '';

                    showFailure(data.error);

                    return;
                }

                if (!data || result.status !== 200 || !data.scanId) {
                    throw result;
                }

                scanId = data.scanId;

                if (data.busy) {
                    // An earlier request for this step is still being
                    // worked on (the connection was cut, the work was
                    // not). Wait for it rather than doing it twice.
                    busy++;

                    if (busy > 60) {
                        throw result;
                    }

                    window.setTimeout(step, 3000);

                    return;
                }

                failures  = 0;
                busy      = 0;
                lastLabel = data.label || lastLabel;

                fill.style.width  = Math.max(1, Math.min(100, data.percent || 0)) + '%';
                label.textContent = lastLabel;

                if (data.done) {
                    window.location.href = doneUrl;

                    return;
                }

                step();
            }).catch(function (result) {
                failures++;

                if (failures <= 4) {
                    // Most likely the step took longer than this server
                    // allows: try again, asking for less work per step.
                    budget = Math.max(2, Math.floor(budget / 2));
                    label.textContent = lastLabel + ' ' + text.retrying;

                    window.setTimeout(step, 2500);

                    return;
                }

                showFailure(describe(result));
            });
        }

        function runScan() {
            if (running) {
                return;
            }

            running  = true;
            scanId   = '';
            budget   = 8;
            failures = 0;
            busy     = 0;
            doneUrl  = window.location.href
                .replace(/([?&])mc_auto_rescan=1&?/, '$1')
                .replace(/[?&]$/, '');

            showOverlay();
            step();
        }

        // The "Scan opnieuw uitvoeren" button is rendered by Joomla core
        // (ToolbarHelper::custom()) and would submit the whole form as
        // task "files.rescan" - one long request. Catching the click
        // here first, before Joomla's own handler sees it, starts the
        // stepped scan instead. Should this script ever fail to load,
        // the button simply falls back to that original behaviour.
        window.addEventListener('click', function (event) {
            var wrapper = document.getElementById('toolbar-refresh');

            if (!wrapper || !(event.target instanceof Node) || !wrapper.contains(event.target)) {
                return;
            }

            event.preventDefault();
            event.stopImmediatePropagation();

            runScan();
        }, true);

        // Auto-rescan after returning from the Options screen (see
        // Files/HtmlView::addToolbar(), which puts "mc_auto_rescan=1" on
        // the Options button's return URL) OR after this component was
        // just updated (see HtmlView::consumeNeedsRescanAfterUpdateFlag(),
        // set by script.php's postflight() so the database never lags
        // behind whatever a new version's scan logic changed).
        //
        // v2.7.18: $hideContentForRescan (both trigger sources combined,
        // computed once server-side in HtmlView::display()) also decided
        // whether the summary/filters/table further up got rendered at
        // all this load - so the person is looking at just the page
        // title and this progress bar, never the previous (guaranteed
        // stale) results.
        if (<?php echo $this->hideContentForRescan ? 'true' : 'false'; ?>) {
            runScan();
        }
    })();
</script>
