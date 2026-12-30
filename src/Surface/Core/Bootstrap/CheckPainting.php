<?php

namespace Surface\Core\Bootstrap;

use Surface\Painting\Painting;
use Surface\Painting\PaintingBridgeRepository;
use Surface\Contracts\Painting\StatesItsNeeds;
use Surface\Contracts\Painting\Mail\PaintingFellBack;
use Surface\Contracts\Painting\Exceptions\PaintingException;
use Surface\Contracts\Core\Bootstrap\TopsideBootstrapper;
use Voyager\Contracts\Core\FrameworkCore;

final class CheckPainting implements TopsideBootstrapper
{
    public function bootstrap(FrameworkCore $app): void
    {
        $wanted = $app['config']->get('painting.default');
        if (!$wanted || Painting::fellBack()) {
            return;
        }
        $libraries = $app->make(PaintingBridgeRepository::class);
        $bridge = $libraries->bridge($wanted);
        $used = $app['config']->get('painting.fallback');
        if (!$bridge && !$used) {
            return;
        }
        $why = !$bridge ? "No painting library [{$wanted}] is registered."
            : ($bridge instanceof StatesItsNeeds ? $bridge->unmet() : null);
        if (is_null($why)) {
            return;
        }
        if (!$used || $used === $wanted || !($second = $libraries->bridge($used))) {
            throw new PaintingException($why);
        }
        if ($second instanceof StatesItsNeeds && !is_null($reason = $second->unmet())) {
            throw new PaintingException("{$why} Fallback [{$used}]: {$reason}");
        }

        $app['config']->set('painting.default', $used);
        $app['log']->warning("Using [{$used}] instead of [{$wanted}]. {$why}");
        $mail = new PaintingFellBack($wanted, $used, $why);
        Painting::recordFallback($mail);
        $app['event-loop']->at(0.0, fn () => $app['signals']->dispatch($mail));
    }
}
