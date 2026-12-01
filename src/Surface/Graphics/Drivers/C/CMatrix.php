<?php

namespace Surface\Graphics\Drivers\C;

use DrawMatrix;
use Surface\Contracts\NutsAndBolts\Matrix;

/** The c driver's matrix: the store's own, counted here as a Matrix. */
class CMatrix extends DrawMatrix implements Matrix {}
