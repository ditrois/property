<?php

namespace App\Providers;

use App\Support\PrivateAdapters;
use Illuminate\Support\ServiceProvider;

final class PrivateAdapterProvider extends ServiceProvider
{
    public function register(): void
    {
        PrivateAdapters::register();
        foreach (array_keys(config('runtime_private.adapters', [])) as $key) {
            $class = PrivateAdapters::className($key);
            $alias = 'App\\PrivateAdapters\\'.str_replace('_', '', ucfirst($key));
            if ($this->app->isAlias($alias) && $this->app->getAlias($alias) !== $class) {
                throw new \RuntimeException('Private adapter container alias collision');
            }
            $this->app->alias($class, $alias);
        }
    }
}
