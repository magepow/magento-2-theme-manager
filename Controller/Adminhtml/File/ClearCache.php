<?php

namespace Magepow\Theme\Controller\Adminhtml\File;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Cache\Manager as CacheManager;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Theme\Model\ThemeFactory;
use Magepow\Theme\Model\ThemeFileManager;
use Psr\Log\LoggerInterface;

class ClearCache extends AbstractFile
{
    public const ADMIN_RESOURCE = 'Magepow_Theme::theme_files_save';

    /**
     * @var CacheManager
     */
    private $cacheManager;

    public function __construct(
        Context $context,
        JsonFactory $jsonFactory,
        ThemeFactory $themeFactory,
        ThemeFileManager $fileManager,
        LoggerInterface $logger,
        CacheManager $cacheManager
    ) {
        parent::__construct($context, $jsonFactory, $themeFactory, $fileManager, $logger);
        $this->cacheManager = $cacheManager;
    }

    public function execute()
    {
        try {
            if (!$this->getRequest()->isPost()) {
                return $this->jsonError(__('Only POST requests are allowed.'), 405, 'method_not_allowed');
            }
            if (!$this->_formKeyValidator->validate($this->getRequest())) {
                return $this->jsonError(__('Invalid Form Key. Please refresh the page.'), 403, 'invalid_form_key');
            }

            $this->getThemeFromRequest();

            $requestedTypes = ['layout', 'block_html', 'full_page', 'translate'];
            $types = array_values(array_intersect($requestedTypes, $this->cacheManager->getAvailableTypes()));
            $this->cacheManager->clean($types);

            return $this->jsonSuccess([
                'types' => $types,
                'message' => __('The relevant caches were cleared.')
            ]);
        } catch (\Throwable $e) {
            return $this->handleException($e, 'clear_cache');
        }
    }
}
