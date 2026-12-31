<?php

declare(strict_types=1);

namespace FMonitor2\YiiRuntime\Assets;

final class CompletionRegisterAssetBundle extends \yii\web\AssetBundle
{
    public $sourcePath = null;
    public $basePath = '@app/app/YiiRuntime/Assets';
    public $baseUrl = '/pilot/assets';
    public $css = ['completion-register.css'];
    public $jsOptions = ['position' => \yii\web\View::POS_END, 'type' => 'module'];

    public function init(): void
    {
        parent::init();
        $this->css = [AssetVersion::file('completion-register.css')];
        $this->js = [AssetVersion::file('object-queue.js')];
    }
}
