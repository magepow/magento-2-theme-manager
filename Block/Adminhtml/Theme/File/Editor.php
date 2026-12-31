<?php

namespace Magepow\Theme\Block\Adminhtml\Theme\File;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Registry;
use Magento\Theme\Model\Theme;
use Magepow\Theme\Model\ThemeFileManager;

class Editor extends Template
{
    /**
     * @var Registry
     */
    private $registry;

    /**
     * @var AuthorizationInterface
     */
    private $authorization;

    /**
     * @var ThemeFileManager
     */
    private $fileManager;

    public function __construct(
        Context $context,
        Registry $registry,
        AuthorizationInterface $authorization,
        ThemeFileManager $fileManager,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->registry = $registry;
        $this->authorization = $authorization;
        $this->fileManager = $fileManager;
    }

    public function getTheme(): ?Theme
    {
        $theme = $this->registry->registry('magepow_theme_file_theme');

        return $theme instanceof Theme ? $theme : null;
    }

    public function getThemeTitle(): string
    {
        $theme = $this->getTheme();

        return $theme ? (string)($theme->getThemeTitle() ?: $theme->getThemePath()) : '';
    }

    public function getThemePath(): string
    {
        $theme = $this->getTheme();

        return $theme ? (string)$theme->getThemePath() : '';
    }

    public function isThemeReadOnly(): bool
    {
        $theme = $this->getTheme();

        return !$theme || $this->fileManager->isThemeReadOnly($theme);
    }

    public function canSave(): bool
    {
        return $this->authorization->isAllowed('Magepow_Theme::theme_files_save');
    }

    public function getJsonConfig(): string
    {
        $theme = $this->getTheme();
        $config = [
            'themeId' => $theme ? (int)$theme->getId() : 0,
            'themePath' => $this->getThemePath(),
            'readOnly' => $this->isThemeReadOnly(),
            'canSave' => $this->canSave(),
            'maxFileSize' => ThemeFileManager::MAX_FILE_SIZE,
            'formKey' => $this->getFormKey(),
            'treeUrl' => $this->getUrl('magepowtheme/file/tree'),
            'readUrl' => $this->getUrl('magepowtheme/file/read'),
            'saveUrl' => $this->getUrl('magepowtheme/file/save'),
            'clearCacheUrl' => $this->getUrl('magepowtheme/file/clearCache'),
            'monacoWorkers' => [
                'editor' => $this->getViewFileUrl('Magepow_Theme::js/vendor/monaco/editor.worker.min.js'),
                'json' => $this->getViewFileUrl('Magepow_Theme::js/vendor/monaco/json.worker.min.js'),
                'css' => $this->getViewFileUrl('Magepow_Theme::js/vendor/monaco/css.worker.min.js'),
                'html' => $this->getViewFileUrl('Magepow_Theme::js/vendor/monaco/html.worker.min.js'),
                'typescript' => $this->getViewFileUrl('Magepow_Theme::js/vendor/monaco/ts.worker.min.js')
            ]
        ];

        $json = json_encode(
            $config,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES
        );

        return $json === false ? '{}' : $json;
    }
}
