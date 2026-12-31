<?php

namespace Magepow\Theme\Controller\Adminhtml\File;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Area;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Registry;
use Magento\Framework\View\Result\PageFactory;
use Magento\Theme\Model\ThemeFactory;

class Index extends Action
{
    public const ADMIN_RESOURCE = 'Magepow_Theme::theme_files';

    /**
     * @var PageFactory
     */
    private $resultPageFactory;

    /**
     * @var ThemeFactory
     */
    private $themeFactory;

    /**
     * @var Registry
     */
    private $registry;

    public function __construct(
        Context $context,
        PageFactory $resultPageFactory,
        ThemeFactory $themeFactory,
        Registry $registry
    ) {
        parent::__construct($context);
        $this->resultPageFactory = $resultPageFactory;
        $this->themeFactory = $themeFactory;
        $this->registry = $registry;
    }

    public function execute()
    {
        $themeId = (int)$this->getRequest()->getParam('theme_id');
        /** @var \Magento\Theme\Model\Theme $theme */
        $theme = $this->themeFactory->create();
        if ($themeId > 0) {
            $theme->load($themeId);
        }

        if ($themeId <= 0 || !$theme->getId() || $theme->getArea() !== Area::AREA_FRONTEND) {
            $this->messageManager->addErrorMessage(__('The requested frontend theme was not found.'));
            /** @var \Magento\Framework\Controller\Result\Redirect $resultRedirect */
            $resultRedirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);

            return $resultRedirect->setPath('magepowtheme/index/index');
        }

        $this->registry->register('magepow_theme_file_theme', $theme, true);

        /** @var \Magento\Framework\View\Result\Page $resultPage */
        $resultPage = $this->resultPageFactory->create();
        $resultPage->getConfig()->getTitle()->prepend(
            __('Theme Files: %1', $theme->getThemeTitle() ?: $theme->getThemePath())
        );

        return $resultPage;
    }
}
