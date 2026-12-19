<?php
declare(strict_types=1);
// Shared explicit relationships; transcript grouping never relocates attempts.
return json_decode(file_get_contents(__DIR__.'/lecture-lab-pairs.json'),true,512,JSON_THROW_ON_ERROR)['pairs'];
