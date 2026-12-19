<?php
declare(strict_types=1);
return [
 'enabled'=>false, // Real automatic processing requires explicit policy/activation approval.
 'cutoff'=>'21:00:00', // Proposed New York cutoff; synthetic acceptance only.
 'cancelledDates'=>[], // Only explicitly reviewed section/date exclusions; never infer cancellations.
];
