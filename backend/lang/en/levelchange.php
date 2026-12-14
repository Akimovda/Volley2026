<?php

return [
    'up_title'    => 'Your level :din went up!',
    'up_body'     => 'Based on your games, you moved up to the level ":level" — rating :to. Keep it up! See details in "My rating".',
    'push_up'     => ':dir: new level — ":level", :to',
    'down_title'  => 'We refined your level :din',
    'down_body'   => 'Based on your games, your level is now ":level", rating :to. Your rating changes with every game and will grow with your wins. See details in "My rating".',
    'push_down'   => ':dir: level refined — ":level", :to',
    // one-time notice for the first recalculation under model v2 (everyone whose level changed)
    'intro_title' => 'We updated the rating calculation',
    'intro_body'  => 'The rating now takes into account the score of every set and only the players who were on the court. Your level :din is ":level", rating :to. See details in "My rating".',
    'push_intro'  => 'Rating calculation updated: :dir — ":level", :to',
    'button'      => 'My rating',
    'dir_classic' => 'Classic',
    'dir_beach'   => 'Beach',
    'in_classic'  => 'in classic volleyball',
    'in_beach'    => 'in beach volleyball',
];
