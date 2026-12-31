<?php
/*
 * The tags to try and what each must give. "was" is what the last published version gave, where that differed.
 *
 * Most use "echoThumb", a stand-in for the thumbnail snippet that shows what srcset asked it for, and a
 * stand-in for Image+'s snippet. The ones marked "needs" make real thumbnails with pThumb.
 */
$php8 = PHP_VERSION_ID >= 80000;

/* What srcset returns when the thumbnail snippet is echoThumb: its answer to the 1x options, and to the 2x options if any */
$echo = function ($image, $options, $options2x = null) {
    return "thumb/{$image}?{$options}" . ($options2x === null ? '' : "\" srcset=\"thumb/{$image}?{$options2x} 2x");
};

return array(
    'prepare' => function ($modx, $site) {
        /* A 1000 x 800 photo with enough detail for the quality to show, and a 300 x 200 one */
        $photo = imagecreatetruecolor(1000, 800);
        for ($i = 0; $i < 4000; $i++) {
            $x = $i * 37 % 1000;
            $y = $i * 91 % 800;
            imagefilledrectangle($photo, $x, $y, $x + 40, $y + 30, $i * 7919 % 0xFFFFFF);
        }
        imagejpeg($photo, $site . '/assets/photo.jpg', 95);
        copy($site . '/assets/photo.jpg', $site . '/assets/my photo.jpg');
        imagepng($photo, $site . '/assets/photo.png');
        imagejpeg(imagescale($photo, 300, 200), $site . '/assets/small.jpg', 95);
        file_put_contents($site . '/assets/broken.jpg', 'not an image');
        file_put_contents($site . '/assets/empty.jpg', '');

        $snippets = array(
            'echoThumb' => 'return "thumb/{$input}?{$options}";',
            'blankThumb' => 'return "";',
            'blankThumbToo' => 'return null;',
            'no2xThumb' => 'return strpos($options, "w=400") === false ? "thumb/" . $input : "";',
            /* Image+ 2 gives only the address when type is thumb, Image+ 3 when tpl is blank. Otherwise it's an <img> */
            'ImagePlus' => '$bare = $tvname === "plus2" ? $type === "thumb" : isset($tpl) && $tpl === "";
                return strpos($tvname, "plusBlank") === 0 ? "" : ($bare ? "" : "<img>") . "plus/{$tvname}/{$docid}?{$options}";',
            /* The size and quality of the real files behind what srcset returned */
            'describe' => <<<'SNIPPET'
preg_match('/^([^"]*)(?:" srcset="(.*) 2x)?$/', $src, $files);
$found = array();
foreach (array_slice($files, 1) as $file) {
    $file = MODX_BASE_PATH . rawurldecode(ltrim($file, '/'));
    $size = is_file($file) ? getimagesize($file) : array(0, 0, 'mime' => 'no file');
    $text = "{$size[0]}x{$size[1]} {$size['mime']}";
    if ($size['mime'] === 'image/jpeg') {
        $jpeg = file_get_contents($file);
        $table = ord($jpeg[strpos($jpeg, "\xFF\xDB") + 5]);
        $qualities = array(3 => 90, 8 => 75, 20 => 40);
        $text .= ' q' . (isset($qualities[$table]) ? $qualities[$table] : "table {$table}");
    }
    $found[] = $text;
}
return implode(', ', $found);
SNIPPET
        );
        foreach ($snippets as $name => $code) {
            $snippet = $modx->newObject('modSnippet');
            $snippet->fromArray(array('name' => $name, 'snippet' => $code));
            $snippet->save();
        }

        $template = $modx->newObject('modTemplate');
        $template->fromArray(array('templatename' => 'Plain', 'content' => '[[*content]]'));
        $template->save();
        $page = function ($title, $content) use ($modx, $template) {
            $resource = $modx->newObject('modResource');
            $resource->fromArray(array('pagetitle' => $title, 'alias' => $title, 'content' => $content, 'published' => 1, 'template' => $template->get('id'), 'context_key' => 'web', 'content_type' => 1));
            $resource->save();
            return $resource->get('id');
        };
        $folder = $modx->newObject('sources.modMediaSource');
        $folder->fromArray(array('name' => 'Assets', 'class_key' => $modx->getObject('sources.modMediaSource', 1)->get('class_key')));
        $folder->setProperties(array('basePath' => 'assets/', 'baseUrl' => 'assets/'));
        $folder->save();
        $tv = function ($name, $type, $page, $value, $media = 1) use ($modx, $template) {
            $tv = $modx->newObject('modTemplateVar');
            $tv->fromArray(array('name' => $name, 'type' => $type, 'default_text' => '', 'display' => 'default', 'output_properties' => array()));
            $tv->save();
            $link = $modx->newObject('modTemplateVarTemplate');
            $link->fromArray(array('tmplvarid' => $tv->get('id'), 'templateid' => $template->get('id')), '', true, true);
            $link->save();
            $row = $modx->newObject('modTemplateVarResource');
            $row->fromArray(array('tmplvarid' => $tv->get('id'), 'contentid' => $page, 'value' => $value));
            $row->save();
            $source = $modx->newObject('sources.modMediaSourceElement');
            $source->fromArray(array('source' => $media, 'object' => $tv->get('id'), 'object_class' => $tv->_class, 'context_key' => 'web'), '', true, true);
            $source->save();
        };
        $ids = array(
            'pthumb' => $modx->getCount('modSnippet', array('name' => 'phpThumbOf')) > 0,
            'sized' => $page('sized', '<img src="[[*photo:srcset=`w=200`]]"><img src="[[srcset? &image=`assets/small.jpg` &w=`200`]]">'),
            'unsized' => $page('unsized', '<img src="[[*picture:srcset]]"><img src="[[*nothing:srcset=`w=200`]]">'),
            'plus' => $page('plus', '<img src="[[*plus3:srcset=`w=200`]]">'),
        );
        $tv('photo', 'image', $ids['sized'], 'assets/photo.jpg');
        $tv('picture', 'image', $ids['unsized'], 'assets/photo.jpg');
        $tv('nothing', 'image', $ids['unsized'], '');
        /* The left 600 x 800 of the photo, the way Image+ 2 and 3 store it, and a TV that holds a plain address */
        $crop2 = '{"sourceImg":{"src":"assets/photo.jpg","width":1000,"height":800,"source":1},"crop":{"x":0,"y":0,"width":600,"height":800},"targetWidth":600,"targetHeight":800,"altTag":""}';
        $tv('plus2', 'imageplus', $ids['plus'], $crop2);
        $tv('plus2in3', 'imageplus', $ids['plus'], $crop2);
        $tv('plusBlank', 'imageplus', $ids['plus'], $crop2);
        $tv('plus3', 'imageplus', $ids['plus'], '{"image":"assets/photo.jpg","sizes":{"crop":{"x":0,"y":0,"cropWidth":600,"cropHeight":800,"originalWidth":1000,"originalHeight":800,"targetWidth":600,"targetHeight":800,"scaleX":1,"scaleY":1}},"altTag":""}');
        $tv('plusBlankSource', 'imageplus', $ids['plus'], '{"image":"photo.jpg","sizes":{"crop":{"cropWidth":600,"cropHeight":800}}}', $folder->get('id'));
        $tv('plusInherit', 'imageplus', $ids['plus'], '{"image":"assets/photo.jpg","sizes":{"crop":{"cropWidth":600,"cropHeight":800}}}');
        $inherit = $modx->getObject('modTemplateVar', array('name' => 'plusInherit'));
        $inherit->set('default_text', '@INHERIT');
        $inherit->save();
        $child = $modx->getObject('modResource', $page('child', ''));
        $child->set('parent', $ids['plus']);
        $child->save();
        $ids['child'] = $child->get('id');
        $tv('plain', 'imageplus', $ids['plus'], 'assets/photo.jpg');
        return $ids;
    },

    'cases' => function ($ids) use ($php8, $echo) {
        $with = function ($snippet, $more = array()) {
            return array('srcset.thumbnail_snippet' => $snippet) + $more;
        };
        /* A tag, the image in [[+img]], and what echoThumb must be asked for now and was asked for before */
        $asks = function ($tag, $image, $expect, $was, $settings = array()) use ($with) {
            return array('tag' => $tag, 'placeholders' => array('img' => $image), 'settings' => $with('echoThumb', $settings), 'expect' => $expect, 'was' => $was);
        };
        $photo = 'assets/photo.jpg';
        $small = 'assets/small.jpg';

        $cases = array(
            'its own core_path' => $asks('[[+img:srcset=`w=200`]]', $photo, $echo($photo, 'q=90&w=200', 'q=40&w=400'), $echo($photo, 'q=0&w=200', 'q=0&w=400'), array('srcset.core_path' => MODX_CORE_PATH . 'components/srcset')),

            /* Sizes and quality */
            'width' => $asks('[[+img:srcset=`w=200`]]', $photo, $echo($photo, 'q=90&w=200', 'q=40&w=400'), $echo($photo, 'q=0&w=200', 'q=0&w=400')),
            'height' => $asks('[[+img:srcset=`h=200`]]', $photo, $echo($photo, 'q=90&h=200', 'q=40&h=400'), $echo($photo, 'q=0&h=200', 'q=0&h=400')),
            'width, height and zoom crop' => $asks('[[+img:srcset=`w=200&h=100&zc=1`]]', $photo, $echo($photo, 'q=90&w=200&h=100&zc=1', 'q=40&w=400&h=200&zc=1'), $echo($photo, 'q=0&w=200&h=100&zc=1', 'q=0&w=400&h=200&zc=1')),
            'q in the tag is for 1x only' => $asks('[[+img:srcset=`w=200&q=80`]]', $photo, $echo($photo, 'q=80&w=200', 'q=40&w=400'), $echo($photo, 'q=80&w=200', 'q=0&w=400')),
            'other quality settings' => $asks('[[+img:srcset=`w=200`]]', $photo, $echo($photo, 'q=70&w=200', 'q=55&w=400'), $echo($photo, 'q=0&w=200', 'q=0&w=400'), array('srcset.compression_1x' => '70', 'srcset.compression_2x' => '55')),
            'quality settings of 0 ask for what the published version did' => $asks('[[+img:srcset=`w=200`]]', $photo, $echo($photo, 'q=0&w=200', 'q=0&w=400'), $echo($photo, 'q=0&w=200', 'q=0&w=400'), array('srcset.compression_1x' => '0', 'srcset.compression_2x' => '0')),
            'image too small for 2x' => $asks('[[+img:srcset=`w=200`]]', $small, $echo($small, 'q=90&w=200'), $echo($small, 'q=0&w=200')),
            'high enough but not wide enough for 2x' => $asks('[[+img:srcset=`w=200&h=50`]]', $small, $echo($small, 'q=90&w=200&h=50'), $echo($small, 'q=0&w=200&h=50')),
            'exactly twice the size' => $asks('[[+img:srcset=`w=500`]]', $photo, $echo($photo, 'q=90&w=500', 'q=40&w=1000'), $echo($photo, 'q=0&w=500', 'q=0&w=1000')),
            'a lower ratio setting' => $asks('[[+img:srcset=`w=200`]]', $small, $echo($small, 'q=90&w=200', 'q=40&w=400'), $echo($small, 'q=0&w=200', 'q=0&w=400'), array('srcset.min_2x_ratio' => '1.5')),

            /* As a snippet */
            'snippet call from the readme' => $asks('[[srcset? &image=`assets/photo.jpg` &w=`200`]]', '', $echo($photo, 'q=90&w=200', 'q=40&w=400'), ''),
            'snippet call with more options' => $asks('[[srcset? &image=`assets/photo.jpg` &w=`200` &h=`100` &zc=`1` &q=`80` &f=`png` &aoe=`0`]]', '', $echo($photo, 'q=80&w=200&h=100&f=png&zc=1', 'q=40&w=400&h=200&f=png&zc=1'), ''),
            'snippet call with image and options' => $asks('[[srcset? &image=`assets/photo.jpg` &options=`w=200`]]', '', $echo($photo, 'q=90&w=200', 'q=40&w=400'), ''),
            'snippet call with input and options' => $asks('[[srcset? &input=`assets/photo.jpg` &options=`w=200`]]', '', $echo($photo, 'q=90&w=200', 'q=40&w=400'), $echo($photo, 'q=0&w=200', 'q=0&w=400')),
            'input wins over image, options over w' => $asks('[[srcset? &input=`assets/photo.jpg` &image=`assets/small.jpg` &options=`w=200` &w=`300`]]', '', $echo($photo, 'q=90&w=200', 'q=40&w=400'), $echo($photo, 'q=0&w=200', 'q=0&w=400')),
            'input with w on its own' => $asks('[[srcset? &input=`/assets/photo.jpg` &w=`200`]]', '', $echo($photo, 'q=90&w=200', 'q=40&w=400'), $photo),
            'input and options, with more on their own' => $asks('[[srcset? &input=`/assets/photo.jpg` &options=`w=200` &h=`100` &zc=`1`]]', '', $echo($photo, 'q=90&h=100&zc=1&w=200', 'q=40&h=200&zc=1&w=400'), $echo($photo, 'q=0&w=200', 'q=0&w=400')),
            'blank input, image used' => $asks('[[srcset? &input=`` &image=`assets/photo.jpg` &w=`200`]]', '', $echo($photo, 'q=90&w=200', 'q=40&w=400'), ''),
            'snippet call without a size' => $asks('[[srcset? &image=`/assets/photo.jpg`]]', '', $photo, ''),
            'snippet call without an image' => array('tag' => '[[srcset? &w=`200`]]', 'expect' => ''),
            'two calls in one page' => $asks('[[+img:srcset=`w=200`]]|[[srcset? &image=`assets/small.jpg` &h=`100`]]', $photo, $echo($photo, 'q=90&w=200', 'q=40&w=400') . '|' . $echo($small, 'q=90&h=100', 'q=40&h=200'), $echo($photo, 'q=0&w=200', 'q=0&w=400') . '|'),

            /* Addresses */
            'leading slash comes off' => $asks('[[+img:srcset=`w=200`]]', '/' . $photo, $echo($photo, 'q=90&w=200', 'q=40&w=400'), $echo($photo, 'q=0&w=200', 'q=0&w=400')),
            'space in the name' => $asks('[[+img:srcset=`w=200`]]', 'assets/my photo.jpg', $echo('assets/my%20photo.jpg', 'q=90&w=200', 'q=40&w=400'), $echo('assets/my%20photo.jpg', 'q=0&w=200', 'q=0&w=400')),
            'no size gives the image back' => array('tag' => '[[+img:srcset]]', 'placeholders' => array('img' => '/' . $photo), 'expect' => $photo),
            'options without a size give the image back' => array('tag' => '[[+img:srcset=`zc=1`]]', 'placeholders' => array('img' => $photo), 'expect' => $photo),
            'no image' => array('tag' => '[[+img:srcset=`w=200`]]', 'placeholders' => array('img' => ''), 'expect' => ''),
            'remote image that does not answer' => $asks('[[+img:srcset=`w=200`]]', 'http://127.0.0.1:9/photo.jpg', $echo('http://127.0.0.1:9/photo.jpg', 'q=90&w=200'), $echo('http://127.0.0.1:9/photo.jpg', 'q=0&w=200')),

            /* Files that can't be read, and odd sizes */
            'missing file' => $asks('[[+img:srcset=`w=200`]]', 'assets/gone.jpg', $echo('assets/gone.jpg', 'q=90&w=200'), $echo('assets/gone.jpg', 'q=0&w=200')),
            'file that is not an image' => $asks('[[+img:srcset=`w=200`]]', 'assets/broken.jpg', $echo('assets/broken.jpg', 'q=90&w=200'), $echo('assets/broken.jpg', 'q=0&w=200')),
            'empty file' => $asks('[[+img:srcset=`w=200`]]', 'assets/empty.jpg', $echo('assets/empty.jpg', 'q=90&w=200'), $echo('assets/empty.jpg', 'q=0&w=200')),
            'a folder' => $asks('[[+img:srcset=`w=200`]]', 'assets', $echo('assets', 'q=90&w=200'), $echo('assets', 'q=0&w=200')),
            'only a slash' => $asks('[[+img:srcset=`w=200`]]', '/', $echo('', 'q=90&w=200'), $php8 ? array('crash' => 'ValueError') : $echo('', 'q=0&w=200')),
            'width of 0' => array('tag' => '[[+img:srcset=`w=0`]]', 'placeholders' => array('img' => $photo), 'expect' => $photo),
            'width that is not a number' => $asks('[[+img:srcset=`w=wide`]]', $photo, $photo, $php8 ? array('crash' => 'DivisionByZeroError') : $echo($photo, 'q=0&w=wide', 'q=0&w=0')),
            'width under 1' => $asks('[[+img:srcset=`w=0.5`]]', $photo, $photo, $php8 ? array('crash' => 'DivisionByZeroError') : $echo($photo, 'q=0&w=0.5', 'q=0&w=0')),
            'negative width' => $asks('[[+img:srcset=`w=-200`]]', $photo, $photo, $echo($photo, 'q=0&w=-200')),
            'bad width, good height' => $asks('[[+img:srcset=`w=auto&h=200`]]', $photo, $echo($photo, 'q=90&h=200', 'q=40&h=400'), $php8 ? array('crash' => 'DivisionByZeroError') : $echo($photo, 'q=0&w=auto&h=200', 'q=0&w=0&h=400')),
            'width in px' => $asks('[[+img:srcset=`w=200px`]]', $photo, $echo($photo, 'q=90&w=200px', 'q=40&w=400'), $echo($photo, 'q=0&w=200px', 'q=0&w=400')),

            /* No thumbnail: the image as it was given, and one line in the log */
            'no such thumbnail snippet' => array('settings' => $with('gone'), 'logs' => 'The snippet "gone" is missing or gave no thumbnail for /assets/photo.jpg.*srcset\.thumbnail_snippet',
                'tag' => '[[+img:srcset=`w=200`]]', 'placeholders' => array('img' => '/' . $photo), 'expect' => '/' . $photo, 'was' => '" srcset=" 2x'),
            'no such thumbnail snippet, no 2x' => array('settings' => $with('goneToo'), 'logs' => 'The snippet "goneToo" is missing',
                'tag' => '[[+img:srcset=`w=200`]]', 'placeholders' => array('img' => '/' . $small), 'expect' => '/' . $small),
            'no such thumbnail snippet, as a snippet' => array('settings' => $with('goneAsWell'), 'logs' => 'The snippet "goneAsWell" is missing',
                'tag' => '[[srcset? &input=`/assets/small.jpg` &options=`w=200`]]', 'expect' => '/' . $small, 'was' => ''),
            'blank setting' => array('settings' => $with(''), 'logs' => 'The snippet "" is missing',
                'tag' => '[[+img:srcset=`w=200`]]', 'placeholders' => array('img' => $photo), 'expect' => $photo, 'was' => '" srcset=" 2x'),
            'blank thumbnail' => array('settings' => $with('blankThumb'), 'logs' => 'The snippet "blankThumb" is missing or gave no thumbnail',
                'tag' => '[[+img:srcset=`w=200`]]', 'placeholders' => array('img' => $photo), 'expect' => $photo, 'was' => '" srcset=" 2x'),
            'two blank thumbnails, logged once' => array('settings' => $with('blankThumbToo'), 'logs' => '^(?!.*blankThumbToo[\s\S]*blankThumbToo)[\s\S]*blankThumbToo',
                'tag' => '[[+img:srcset=`w=200`]]|[[+img:srcset=`w=300`]]', 'placeholders' => array('img' => $photo), 'expect' => "{$photo}|{$photo}", 'was' => '" srcset=" 2x|" srcset=" 2x'),
            'only the 2x thumbnail is blank' => array('settings' => $with('no2xThumb'), 'logs' => 'The snippet "no2xThumb"',
                'tag' => '[[+img:srcset=`w=200`]]', 'placeholders' => array('img' => $photo), 'expect' => "thumb/{$photo}", 'was' => "thumb/{$photo}\" srcset=\" 2x"),

            /* Real thumbnails, with pThumb under the default name phpThumbOf */
            'pThumb' => array('needs' => true, 'tag' => '[[+img:srcset=`w=200`]]', 'placeholders' => array('img' => $photo),
                'expect' => array('match' => '^/assets/components/phpthumbof/cache/photo\.[0-9a-f]{32}\.jpg" srcset="/assets/components/phpthumbof/cache/photo\.[0-9a-f]{32}\.jpg 2x$')),
            'pThumb: size and quality' => array('needs' => true, 'tag' => '[[describe? &src=`[[+img:srcset=`w=200`]]`]]', 'placeholders' => array('img' => $photo),
                'expect' => '200x160 image/jpeg q90, 400x320 image/jpeg q40', 'was' => '200x160 image/jpeg q75, 400x320 image/jpeg q75'),
            'pThumb: as a snippet, cropped' => array('needs' => true, 'tag' => '[[describe? &src=`[[srcset? &image=`/assets/photo.jpg` &w=`200` &h=`100` &zc=`1`]]`]]',
                'expect' => '200x100 image/jpeg q90, 400x200 image/jpeg q40', 'was' => '0x0 no file'),
            'pThumb: space in the name' => array('needs' => true, 'tag' => '[[describe? &src=`[[+img:srcset=`w=200`]]`]]', 'placeholders' => array('img' => 'assets/my photo.jpg'),
                'expect' => '200x160 image/jpeg q90, 400x320 image/jpeg q40', 'was' => '200x160 image/jpeg q75, 400x320 image/jpeg q75'),
            'pThumb: PNG' => array('needs' => true, 'tag' => '[[describe? &src=`[[+img:srcset=`w=200`]]`]]', 'placeholders' => array('img' => 'assets/photo.png'), 'expect' => '200x160 image/png, 400x320 image/png'),
            'pThumb: missing file' => array('needs' => true, 'tag' => '[[+img:srcset=`w=200`]]', 'placeholders' => array('img' => '/assets/gone.jpg'), 'expect' => 'assets/gone.jpg', 'logs' => '\[pThumb\][\s\S]*File not found'),
        );

        /* Image+: the size of the crop decides if there is a 2x */
        $plus = function ($tv, $input, $options, $expect, $was) use ($ids, $asks) {
            $url = "plus/{$tv}/{$ids['plus']}?";
            return $asks("[[srcset? &input=`[[+img]]` &tvName=`{$tv}` &id=`{$ids['plus']}` &options=`{$options}`]]", $input, str_replace('URL?', $url, $expect), str_replace('URL?', $url, $was));
        };
        $json = '{"image":"assets/photo.jpg"}';
        return $cases + array(
            'Image+ 2' => $plus('plus2', $photo, 'w=200', 'URL?q=90&w=200" srcset="URL?q=40&w=400 2x', 'URL?q=0&w=200" srcset="URL?q=0&w=400 2x'),
            'Image+ 2, crop too small for 2x' => $plus('plus2', $photo, 'w=400', 'URL?q=90&w=400', 'URL?q=0&w=400'),
            'Image+ 3' => $plus('plus3', $json, 'w=200', 'URL?q=90&w=200" srcset="URL?q=40&w=400 2x', $echo($json, 'q=0&w=200')),
            'Image+ 3, crop too small for 2x' => $plus('plus3', $json, 'w=400', 'URL?q=90&w=400', $echo($json, 'q=0&w=400')),
            'Image+ 3, the TV itself gives an address' => $plus('plus3', $photo, 'w=200', $echo($photo, 'q=90&w=200', 'q=40&w=400'), $echo($photo, 'q=0&w=200', 'q=0&w=400')),
            'Image+ 3, value saved by Image+ 2' => $plus('plus2in3', $photo, 'w=200', 'URL?q=90&w=200" srcset="URL?q=40&w=400 2x', '<img>URL?q=0&w=200" srcset="<img>URL?q=0&w=400 2x'),
            'Image+ TV with a plain address' => $plus('plain', $photo, 'w=200', $echo($photo, 'q=90&w=200', 'q=40&w=400'), $echo($photo, 'q=0&w=200', 'q=0&w=400')),
            'Image+ value from the parent page' => $asks('[[srcset? &input=`[[+img]]` &tvName=`plusInherit` &id=`' . $ids['child'] . '` &options=`w=200`]]', $json,
                "plus/plusInherit/{$ids['child']}?q=90&w=200\" srcset=\"plus/plusInherit/{$ids['child']}?q=40&w=400 2x", $echo($json, 'q=0&w=200')),
            /* logged once per page, so only the first of these has a line in the log */
            'Image+ gives nothing' => array('logs' => 'The snippet "ImagePlus" is missing or gave no thumbnail')
                + $plus('plusBlank', $photo, 'w=200', $echo($photo, 'q=90&w=200', 'q=40&w=400'), '" srcset=" 2x'),
            'Image+ gives nothing, the input is its raw value' => $plus('plusBlank', '{"sourceImg":{"src":"assets/photo.jpg"}}', 'w=200', $echo($photo, 'q=90&w=200', 'q=40&w=400'), '" srcset=" 2x'),
            'Image+ gives nothing, the image is in a media source' => $plus('plusBlankSource', '{"image":"photo.jpg"}', 'w=200', $echo($photo, 'q=90&w=200', 'q=40&w=400'), $echo('{"image":"photo.jpg"}', 'q=0&w=200')),
            'neither Image+ nor the thumbnail snippet gives anything' => array('settings' => $with('goneForPlus'), 'logs' => 'The snippet "goneForPlus" is missing')
                + $plus('plusBlank', '{"sourceImg":{"src":"assets/photo.jpg"}}', 'w=200', $photo, '" srcset=" 2x'),
        );
    },

    'pages' => function ($ids) {
        $pages = array(
            'TVs without a size or an image' => array('id' => $ids['unsized'], 'body' => '<img src="assets/photo.jpg"><img src="">'),
        );
        $url = 'plus/plus3/' . $ids['plus'];
        $pages['Image+ 3 TV'] = array(
            'id' => $ids['plus'],
            'has' => array("<img src=\"{$url}?q=90&w=200\" srcset=\"{$url}?q=40&w=400 2x\">"),
            'was' => array('has' => array('<img src="{"image":')),
        );
        if ($ids['pthumb']) {
            $pages['TV and snippet call'] = array(
                'id' => $ids['sized'],
                'has' => array('<img src="/assets/components/phpthumbof/cache/photo.', '.jpg" srcset="/assets/components/phpthumbof/cache/photo.', '.jpg 2x">', '<img src="/assets/components/phpthumbof/cache/small.'),
                'was' => array('has' => array('<img src="/assets/components/phpthumbof/cache/photo.', '.jpg" srcset="/assets/components/phpthumbof/cache/photo.', '.jpg 2x">', '<img src="">')),
            );
        }
        return $pages;
    },
);
