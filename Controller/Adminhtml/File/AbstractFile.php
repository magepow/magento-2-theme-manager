<?php

namespace Magepow\Theme\Controller\Adminhtml\File;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Area;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Theme\Model\Theme;
use Magento\Theme\Model\ThemeFactory;
use Magepow\Theme\Model\Exception\FileConflictException;
use Magepow\Theme\Model\ThemeFileManager;
use Psr\Log\LoggerInterface;

abstract class AbstractFile extends Action
{
    public const ADMIN_RESOURCE = 'Magepow_Theme::theme_files';

    /**
     * @var JsonFactory
     */
    protected $jsonFactory;

    /**
     * @var ThemeFactory
     */
    protected $themeFactory;

    /**
     * @var ThemeFileManager
     */
    protected $fileManager;

    /**
     * @var LoggerInterface
     */
    protected $logger;

    public function __construct(
        Context $context,
        JsonFactory $jsonFactory,
        ThemeFactory $themeFactory,
        ThemeFileManager $fileManager,
        LoggerInterface $logger
    ) {
        parent::__construct($context);
        $this->jsonFactory = $jsonFactory;
        $this->themeFactory = $themeFactory;
        $this->fileManager = $fileManager;
        $this->logger = $logger;
    }

    /**
     * @throws LocalizedException
     */
    protected function getThemeFromRequest(): Theme
    {
        $themeId = (int)$this->getRequest()->getParam('theme_id');
        if ($themeId <= 0) {
            throw new LocalizedException(__('A valid theme ID is required.'));
        }

        /** @var Theme $theme */
        $theme = $this->themeFactory->create();
        $theme->load($themeId);

        if (!$theme->getId() || $theme->getArea() !== Area::AREA_FRONTEND) {
            throw new LocalizedException(__('The requested frontend theme was not found.'));
        }

        return $theme;
    }

    protected function jsonSuccess(array $data = [], int $httpCode = 200): Json
    {
        $result = $this->jsonFactory->create();
        $result->setHttpResponseCode($httpCode);

        return $result->setData(array_merge(['success' => true], $data));
    }

    protected function jsonError(
        string $message,
        int $httpCode = 400,
        string $code = 'error',
        array $extra = []
    ): Json {
        $result = $this->jsonFactory->create();
        $result->setHttpResponseCode($httpCode);

        return $result->setData(array_merge([
            'success' => false,
            'code' => $code,
            'message' => $message
        ], $extra));
    }

    protected function handleException(\Throwable $e, string $context): Json
    {
        if ($e instanceof FileConflictException) {
            return $this->jsonError($e->getMessage(), 409, 'conflict');
        }
        if ($e instanceof LocalizedException) {
            return $this->jsonError($e->getMessage(), 400);
        }

        $this->logger->critical($e, ['context' => $context]);

        return $this->jsonError(__('An unexpected error occurred while processing the theme file.'), 500);
    }
}
