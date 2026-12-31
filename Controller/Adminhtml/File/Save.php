<?php

namespace Magepow\Theme\Controller\Adminhtml\File;

use Magento\Framework\Exception\LocalizedException;

class Save extends AbstractFile
{
    public const ADMIN_RESOURCE = 'Magepow_Theme::theme_files_save';

    public function execute()
    {
        try {
            if (!$this->getRequest()->isPost()) {
                return $this->jsonError(__('Only POST requests are allowed.'), 405, 'method_not_allowed');
            }
            if (!$this->_formKeyValidator->validate($this->getRequest())) {
                return $this->jsonError(__('Invalid Form Key. Please refresh the page.'), 403, 'invalid_form_key');
            }

            $theme = $this->getThemeFromRequest();
            $path = $this->getRequest()->getParam('path', '');
            $content = $this->getRequest()->getParam('content', '');
            $hash = $this->getRequest()->getParam('hash', '');

            if (!is_string($path) || $path === '' || !is_string($content) || !is_string($hash)) {
                throw new LocalizedException(__('Invalid file save request.'));
            }

            $file = $this->fileManager->saveFile($theme, $path, $content, $hash);

            return $this->jsonSuccess([
                'file' => $file,
                'message' => __('The file was saved successfully.')
            ]);
        } catch (\Throwable $e) {
            return $this->handleException($e, 'save');
        }
    }
}
