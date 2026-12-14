<?php

declare(strict_types=1);

// The report browser. Shipped in all seven default locales, model-authored rather than machine
// translated, and informal throughout — the same register the widget uses, because a host
// looking at their own feedback is not being addressed by a form letter.

return [
    'title' => 'Feedback reports',
    'no_table_title' => 'No reports table',
    'no_table' => 'The optional reports migration has not been published and run, so there is nothing stored to browse.',
    'filter_mode' => 'Mode',
    'filter_category' => 'Category',
    'filter_from' => 'From',
    'filter_to' => 'To',
    'any' => 'Any',
    'clear' => 'Clear filters',
    'none_title' => 'Nothing to show',
    'none' => 'No report matches these filters.',
    'none_yet' => 'No report has been sent yet.',
    'caption' => 'Feedback reports, newest first',
    'col_date' => 'Received',
    'col_mode' => 'Mode',
    'col_category' => 'Category',
    'modes' => [
        'modal' => 'Dialog',
        'inline' => 'Inline',
    ],
    'col_subject' => 'Subject',
    'col_reporter' => 'Reported by',
    'col_actions' => 'Actions',
    'guest' => 'Guest',
    'open' => 'Open',
    'delete' => 'Delete',
    'confirm_delete' => 'Delete this report and its attachments? You cannot undo it.',
    'delete_failed' => 'The files of this report could not be deleted, so the report is kept. Try again later.',
    'deleted' => 'The report and its attachments are deleted.',
    'detail' => 'Report detail',
    'untitled' => 'Untitled report',
    'close' => 'Close',
    'attachment_alt' => 'Screenshot attached to this report',
    'pagination' => 'Report pages',
    'newer' => 'Newer',
    'older' => 'Older',
    'page_of' => 'Page :page of :pages',

];
