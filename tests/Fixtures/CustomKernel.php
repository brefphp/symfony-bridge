<?php declare(strict_types=1);

namespace Bref\SymfonyBridge\Test\Fixtures;

use Bref\SymfonyBridge\BrefKernelTrait;

class CustomKernel extends CustomBaseKernel
{
    use BrefKernelTrait;
}
