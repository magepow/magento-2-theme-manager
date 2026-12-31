<?php

namespace Magepow\Theme\Controller\Adminhtml\File;

use Magento\Framework\Exception\LocalizedException;

class Tree extends AbstractFile
{
    public function execute()
    {
        try {
            $theme = $this->getThemeFromRequest();
            $path = $this->getRequest()->getParam('path', '');
            if (!is_string($path)) {
                throw new LocalizedException(__('Invalid directory path.'));
            }

            return $this->jsonSuccess($this->fileManager->listDirectory($theme, $path));
        } catch (\Throwable $e) {
            return $this->handleException($e, 'tree');
        }
    }
}
