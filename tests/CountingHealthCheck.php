<?php namespace NpmWeb\LaravelHealthCheck\Tests;

use NpmWeb\LaravelHealthCheck\Checks\AbstractHealthCheck;

class CountingHealthCheck extends AbstractHealthCheck
{
    public static $runs = [];
    public static $built = [];

    public function setInstanceName($name)
    {
        self::$built[] = $name;
        return parent::setInstanceName($name);
    }

    public function getType()
    {
        return 'counting';
    }

    public function check()
    {
        self::$runs[] = $this->getInstanceName();
        return true;
    }
}
