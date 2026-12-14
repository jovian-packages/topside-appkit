<?php

namespace Jovian\UIToolkits\Appkit\UI;

use NSRect;
use NSURL;
use NSURLRequest;
use ObjCDelegate;
use WKWebView;
use Surface\Toolkits\UI\TKWebView;

class AppkitWebView extends TKWebView
{
    protected WKWebView $view;

    protected ?ObjCDelegate $delegate = null;

    public function native(): WKWebView
    {
        return $this->view;
    }

    protected function bootstrapNative(): void
    {
        $this->view = WKWebView::initWithFrame(new NSRect(0, 0, 400, 300));
        $this->delegate = new ObjCDelegate('WKNavigationDelegate');
        $this->delegate->on('webView:didFinishNavigation:', function (): void {
            $this->loaded($this->view->URL()?->absoluteString() ?? ($this->url ?? ''));
        });
        $this->delegate->on('webView:didFailNavigation:withError:', function ($webView, $nav, $error): void {
            $msg = method_exists($error, 'localizedDescription') ? (string) $error->localizedDescription() : 'navigation failed';
            $this->failed($msg);
        });
        $this->delegate->on('webView:didFailProvisionalNavigation:withError:', function ($webView, $nav, $error): void {
            $msg = method_exists($error, 'localizedDescription') ? (string) $error->localizedDescription() : 'navigation failed';
            $this->failed($msg);
        });
        $this->view->setNavigationDelegate($this->delegate);

        if (!is_null($this->url)) {
            $this->applyUrl($this->url);
        }
    }

    protected function applyUrl(string $url): void
    {
        $nsUrl = NSURL::URLWithString($url);
        if (!is_null($nsUrl)) {
            $this->view->loadRequest(NSURLRequest::requestWithURL($nsUrl));
        }
    }

    protected function applyHtml(string $html, ?string $baseUrl): void
    {
        $base = !is_null($baseUrl) ? NSURL::URLWithString($baseUrl) : null;
        $this->view->loadHTMLStringBaseURL($html, $base);
    }

    protected function applyVisible(bool $visible): void
    {
        $this->view->setHidden(!$visible);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->view->setAlphaValue($enabled ? 1.0 : 0.5);
    }

    protected function destroyNative(): void
    {
        $this->view->setNavigationDelegate(null);
        $this->delegate = null;
        $this->view->removeFromSuperview();
    }
}
