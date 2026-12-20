<?php

// 0.5.9: other names for a skill ("GenAI" for "Generative AI"), used by Job Match.
return [
    "ALTER TABLE skills ADD COLUMN aliases VARCHAR(255) NULL",
];
