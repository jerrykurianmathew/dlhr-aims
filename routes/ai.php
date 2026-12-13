<?php

use App\Mcp\Servers\AimsServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::oauthRoutes();

Mcp::web('/mcp/aims', AimsServer::class)
    ->middleware(['auth:api', 'throttle:60,1']);
