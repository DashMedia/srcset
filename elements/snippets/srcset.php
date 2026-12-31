<?php
/**
 * @name srcset
 * @description Makes 1x and 2x thumbnails of an image and returns them for its src and srcset attributes
 *
 * USAGE
 *
 *  <img src="[[*tvName:srcset=`w=200`]]">
 *  <img src="[[*tvName:srcset=`w=200&h=100&zc=1`]]">
 *  <img src="[[srcset? &image=`path/to/image.jpg` &w=`200` &h=`100` &zc=`1`]]">
 *
 * Variables
 * ---------
 * @var string $input image path
 * @var string $image image path, when called as a snippet
 * @var string $options a phpThumb options string
 * @var modX $modx
 * @var array $scriptProperties
 *
 *
 * @package srcset
 */
// Only do the work if there is actually an image
if (empty($input) && empty($image)) {
    return isset($input) ? $input : '';
}
if (!class_exists('SrcSet', false)) {
    $core_path = $modx->getOption('srcset.core_path', null, MODX_CORE_PATH . 'components/srcset/');
    require_once rtrim($core_path, '/') . '/model/SrcSet.php';
}
$srcset = new SrcSet($modx, $scriptProperties);
return $srcset->getSrc();
