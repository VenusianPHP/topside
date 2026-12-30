<?php

namespace Surface\Contracts\Painting;

/**
 * Implemented by a painting bridge whose painters run shaders for their numbers: each is a Computes.
 * It is asked before any painter is made, so an application that needs one can say what is wrong
 * before it opens a window.
 */
interface OffersCompute {}
