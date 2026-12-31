<?php

class SrcSet
{

    /**
     * @var modX $modx
     */
    private $modx;
    /**
     * @var array $scriptProperties snippet script properties
     */
    private $scriptProperties;
    /**
     * @var string $tvName Name of TV holding Image path
     */
    private $tvName;
    /**
     * @var int $id The Doc ID of the page holding the tv value
     */
    private $id;
    /**
     * @var string $input File path to image
     */
    private $input;
    /**
     * @var string $original The image as it was given, before the leading slash is taken off
     */
    private $original;
    /**
     * @var array $processedOptions array of values from $options string
     */
    private $processedOptions;

    /**
     * @var array $imageSize[0] = width, $imageSize[1] = height
     */
    private $imageSize;
    private $thumbSnippet;

    private $min2xRatio;
    private $compression1x;
    private $compression2x;

    /**
     * @var array $optionNames phpThumb options that can be given one by one in a snippet call
     */
    private $optionNames = array('w', 'h', 'wp', 'hp', 'wl', 'hl', 'ws', 'hs', 'f', 'q', 'sx', 'sy', 'sw', 'sh', 'zc', 'bg', 'bc', 'fltr', 'ra', 'ar', 'aoe', 'far', 'iar', 'maxb');

    /**
     * @var array $logged Snippets already reported in this request, so a page of images gives one line in the log
     */
    private static $logged = array();

    /**
     * SrcSet constructor.
     * @param modX $modx
     * @param array $scriptProperties
     */
    public function __construct($modx, $scriptProperties)
    {
        $this->modx = $modx;
        $this->scriptProperties = $scriptProperties;
        $this->thumbSnippet = (string) $modx->getOption('srcset.thumbnail_snippet');
        $this->min2xRatio = floatval($modx->getOption('srcset.min_2x_ratio'));
        $this->compression1x = intval($modx->getOption('srcset.compression_1x'));
        $this->compression2x = intval($modx->getOption('srcset.compression_2x'));
    }

    /**
     * @return string The src value containing srcset attributes for the given image
     */
    public function getSrc(){
        $srcStrings = null;
        $this->processOptions();
        if(empty($this->processedOptions['w'])&& empty($this->processedOptions['h'])){
            // no valid reference dimension, return original
            return $this->input;
        }

        //check if we're dealing with an imagePlus tv
        if(!empty($this->tvName)){
            $inputTv = $this->modx->getObject('modTemplateVar', array('name'=>$this->tvName));

            if(!empty($inputTv) && $inputTv->get('type') == 'imageplus'){
                 $srcStrings = $this->processImagePlus($inputTv);
            }
        }

        if(!is_array($srcStrings)){
            $srcStrings = $this->processImageString();
        }

        if(!is_array($srcStrings)){
            return $this->original;
        }

        foreach($srcStrings as &$imageString){
          $imageString = str_replace(' ', '%20', $imageString);
        }

        //markup contains leading and trailing double quotes
        $output = $srcStrings['x1'];
        if(isset($srcStrings['x2'])){
            $output .= "\" srcset=\"{$srcStrings['x2']} 2x";
        }
        return $output;
    }

    /**
     * @description process scriptProperties into usage variables
     */
    private function processOptions(){
        //first grab name based on the name of the TV
        $this->tvName = $this->modx->getOption('name', $this->scriptProperties);
        //check if tv name has been manually passed, overrides assumed name
        $this->tvName = $this->modx->getOption('tvName', $this->scriptProperties, $this->tvName);

        //current resource ID
        $this->id = $this->modx->resource ? $this->modx->resource->get('id') : 0;
        //check if ID has been manually passed, overrides assumed ID
        $this->id = $this->modx->getOption('id', $this->scriptProperties,$this->id );

        //check if image has been explicitly set
        $this->input = $this->modx->getOption('image', $this->scriptProperties);
        //override with input value (output modifier usage)
        $this->input = $this->modx->getOption('input', $this->scriptProperties, $this->input, true);

        $this->original = (string) $this->input;
        $this->input = ltrim($this->original, '/\\');
        //default options
        $this->processedOptions = array(
            'q' => $this->compression1x
        );

        //options given one by one (snippet usage), the options string wins over these
        foreach ($this->optionNames as $name) {
            if(!empty($this->scriptProperties[$name]) && is_scalar($this->scriptProperties[$name])){
                $this->processedOptions[$name] = $this->scriptProperties[$name];
            }
        }

        $options = (string) $this->modx->getOption('options', $this->scriptProperties);
        $options = explode('&', $options);
        foreach ($options as $option) {
            $vars = explode('=',$option);
            if(!empty($vars[0]) && !empty($vars[1])){
                $this->processedOptions[$vars[0]] = $vars[1];
            }
        }

        //a width or height that isn't a whole number above 0 can't be used
        foreach (array('w', 'h') as $name) {
            if(isset($this->processedOptions[$name]) && intval($this->processedOptions[$name]) < 1){
                unset($this->processedOptions[$name]);
            }
        }
    }


    /**
     * @param modTemplateVar $inputTv
     * @return array|null SrcStrings
     */
    private function processImagePlus($inputTv){
        $tvValue = json_decode((string) $inputTv->processBindings($inputTv->getValue($this->id), $this->id), true);
        if(!empty($tvValue['sourceImg']['src'])){
            //Image+ 2
            $crop = isset($tvValue['crop']) ? $tvValue['crop'] : array();
            $image = $tvValue['sourceImg']['src'];
            $width = 'width';
            $height = 'height';
        } elseif(!empty($tvValue['image']) && strpos($this->input, '{') === 0){
            //Image+ 3, unless the TV's own output settings have already made an image address of it
            $crop = !empty($tvValue['sizes']) ? reset($tvValue['sizes']) : array();
            $image = $tvValue['image'];
            $width = 'cropWidth';
            $height = 'cropHeight';
        } else {
            return null;
        }
        $this->imageSize = array(
            isset($crop[$width]) ? intval($crop[$width]) : 0,
            isset($crop[$height]) ? intval($crop[$height]) : 0
        );
        $srcStrings = $this->getSrcStrings('ImagePlus', array(
            'tvname'=> $inputTv->get('name'),
            'type'=>'thumb', //Image+ 2: only the address
            'tpl'=>'', //Image+ 3: only the address
            'docid'=>$this->id
        ));
        if(!$srcStrings && strpos($this->input, '{') === 0){
            //no crop, and the input is the TV's raw value: carry on with the whole image
            $page = $this->modx->getObject('modResource', (int) $this->id);
            $source = $inputTv->getSource($page ? $page->get('context_key') : $this->modx->context->get('key'));
            if($source && !preg_match('/^(https?:)?\/\//i', $image)){
                $source->initialize();
                $image = $source->prepareOutputUrl($image);
            }
            $this->original = $image;
            $this->input = ltrim($this->original, '/\\');
        }
        return $srcStrings;
    }

    /**
     * @return array|null SrcStrings
     */
    private function processImageString(){
        $this->imageSize = $this->getImageSize();
        return $this->getSrcStrings($this->thumbSnippet, array(
            'input' => $this->input
        ));
    }

    /**
     * @return array width and height, 0 and 0 if the image can't be read
     */
    private function getImageSize(){
        if($this->input === ''){
            return array(0, 0);
        }
        //a missing image is not worth a PHP warning. MODX logs those even after an @
        set_error_handler(function () {
            return true;
        });
        $size = getimagesize($this->input);
        restore_error_handler();
        return $size ? $size : array(0, 0);
    }

    /**
     * @param string $snippet Name of the snippet that makes the thumbnails
     * @param array $snippetOptions Its properties, without the options string
     * @return array|null SrcStrings, null if there is no thumbnail
     */
    private function getSrcStrings($snippet, $snippetOptions){
        $snippetOptions['options'] = $this->getOptionStrings();
        $srcStrings = array(
            'x1' => (string) $this->modx->runSnippet($snippet, $snippetOptions)
        );
        if($srcStrings['x1'] !== '' && $this->is2x()){
            $snippetOptions['options'] = $this->getOptionStrings($this->get2xOptions());
            $srcStrings['x2'] = (string) $this->modx->runSnippet($snippet, $snippetOptions);
        }
        if(in_array('', $srcStrings, true)){
            $this->logNoThumbnail($snippet);
            unset($srcStrings['x2']);
        }
        return $srcStrings['x1'] !== '' ? $srcStrings : null;
    }

    private function logNoThumbnail($snippet){
        if(isset(self::$logged[$snippet])){
            return;
        }
        self::$logged[$snippet] = true;
        $advice = $snippet === $this->thumbSnippet
            ? 'Install pThumb, or put the name of your thumbnail snippet in the system setting srcset.thumbnail_snippet.'
            : 'Check that Image+ is installed.';
        $modx = $this->modx;
        $modx->log($modx::LOG_LEVEL_ERROR, "[srcset] The snippet \"{$snippet}\" is missing or gave no thumbnail for {$this->original}. {$advice}");
    }

    private function get2xOptions(){
        $options = $this->processedOptions;
        if(isset($options['w'])){
            $options['w'] *= 2;
        }
        if(isset($options['h'])){
            $options['h'] *= 2;
        }
        $options['q'] = $this->compression2x;
        return $options;
    }

    private function getOptionStrings($options = null){
        if(is_null($options)){
            $options = $this->processedOptions;
        }
        $optionStrings = array();
        foreach ($options as $option => $value) {
            $optionStrings[] = "{$option}={$value}";
        }
        return implode('&',$optionStrings);
    }

    private function is2x(){
        $is2x = true;
        if(!empty($this->processedOptions['w'])){
            $this->processedOptions['w'] = intval($this->processedOptions['w']);
            if($this->imageSize[0] / $this->processedOptions['w'] < $this->min2xRatio){
                $is2x = false;
            }
        }
        if(!empty($this->processedOptions['h'])){
            $this->processedOptions['h'] = intval($this->processedOptions['h']);
            if($this->imageSize[1] / $this->processedOptions['h'] < $this->min2xRatio){
                $is2x = false;
            }
        }
        return $is2x;
    }
}