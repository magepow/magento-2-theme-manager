<?php

namespace Magepow\Theme\Controller\Adminhtml\File;

use Magento\Framework\Exception\LocalizedException;

class Read extends AbstractFile
{
    public function execute()
    {
        try {
            $theme = $this->getThemeFromRequest();
            $path = $this->getRequest()->getParam('path', '');
            if (!is_string($path) || $path === '') {
                throw new LocalizedException(__('A file path is required.'));
            }

            return $this->jsonSuccess(['file' => $this->fileManager->readFile($theme, $path)]);
        } catch (\Throwable $e) {
            return $this->handleException($e, 'read');
        }
    }
}
