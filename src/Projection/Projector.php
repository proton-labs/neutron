<?php

declare(strict_types=1);

namespace Neutron\Projection;

use Proton\Event\EventListener;

interface Projector extends EventListener
{
    public function reset(): void;
}
