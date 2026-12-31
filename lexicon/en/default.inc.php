<?php
/**
 * English names and descriptions of the system settings
 *
 * @package srcset
 */

$_lang['setting_srcset.thumbnail_snippet'] = 'Thumbnail generation snippet';
$_lang['setting_srcset.thumbnail_snippet_desc'] = 'Any snippet which accepts phpThumb style options should work. pThumb is recommended, and answers to the name phpThumbOf';
$_lang['setting_srcset.min_2x_ratio'] = 'Minimum ratio for 2x thumbnail';
$_lang['setting_srcset.min_2x_ratio_desc'] = 'Decimal value. The 2x thumbnail is only made if the original image is at least this many times the size asked for';
$_lang['setting_srcset.compression_1x'] = 'Default 1x quality for thumbnails';
$_lang['setting_srcset.compression_1x_desc'] = '1 to 95. Used unless the tag has its own q';
$_lang['setting_srcset.compression_2x'] = 'Default 2x quality for thumbnails';
$_lang['setting_srcset.compression_2x_desc'] = '1 to 95. Always used for the 2x thumbnail, whatever q the tag has';
