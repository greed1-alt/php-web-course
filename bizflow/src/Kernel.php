<?php

/*
 * Что это: Ядро приложения Symfony (стандартный файл).
 * Что делает: Загружает бандлы, конфигурацию из config/ и маршруты; используется public/index.php и
 *   bin/console.
 */

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;
}
