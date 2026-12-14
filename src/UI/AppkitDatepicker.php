<?php

namespace Jovian\UIToolkits\Appkit\UI;

use DateTimeImmutable;
use NSDate;
use NSRect;
use ObjCTarget;
use NSDatePicker;
use Surface\Toolkits\UI\TKDatepicker;

class AppkitDatepicker extends TKDatepicker
{
    protected NSDatePicker $view;

    protected ?ObjCTarget $target = null;

    public function native(): NSDatePicker { return $this->view; }

    protected function bootstrapNative(): void
    {
        $this->view = NSDatePicker::initWithFrame(new NSRect(0, 0, 160, 26));
        $this->applyDate($this->date);
        $this->target = new ObjCTarget(function (): void {
            $timestamp = (int) round($this->view->dateValue()->timeIntervalSince1970());
            $this->changed((new DateTimeImmutable())->setTimestamp($timestamp));
        });
        $this->view->setTarget($this->target);
        $this->view->setAction(ObjCTarget::ACTION);
    }

    protected function applyDate(DateTimeImmutable $date): void
    {
        $this->view->setDateValue(NSDate::dateWithTimeIntervalSince1970((float) $date->getTimestamp()));
    }

    protected function applyVisible(bool $visible): void { $this->view->setHidden(!$visible); }
    protected function applyEnabled(bool $enabled): void { $this->view->setEnabled($enabled); }

    protected function destroyNative(): void
    {
        $this->view->setTarget(null);
        $this->target = null;
        $this->view->removeFromSuperview();
    }
}
