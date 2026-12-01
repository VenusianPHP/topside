<?php

namespace Surface\Graphics\Drivers\C;

use DrawSolidPaint;
use Surface\Contracts\NutsAndBolts\SolidPaint;

/** The c driver's solid paint: the store's own, counted here as a SolidPaint. */
class CSolidPaint extends DrawSolidPaint implements SolidPaint {}
