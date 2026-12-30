<?php

declare(strict_types=1);

return [
    // Issued by Ponte, one per connection, and shown once on its Conexão tab. Signs every
    // call to the manifest, to resolve and to the capabilities.
    'connection_secret' => env('PONTE_CONNECTION_SECRET'),
];
