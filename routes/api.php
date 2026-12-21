<?php

use App\Http\Controllers\Admin\ThirdPartyPluginController;
use App\Http\Controllers\Api\ChatCompletionsController;
use App\Http\Controllers\Api\HostingMcpController;
use Illuminate\Support\Facades\Route;

Route::get('plugins', [ThirdPartyPluginController::class, 'publicIndex'])
    ->middleware('throttle:60,1');

// Demo embed tracking beacon
Route::post('demo-embed/track', [App\Http\Controllers\DemoWebsiteController::class, 'trackEmbed'])
    ->middleware('throttle:60,1');

// Endpoint OpenAI-compatible utk customer (Hermes agent, code editor, dsb).
Route::get('v1', function () {
    return response()->json([
        'name' => 'WSCRM AI API',
        'chat_completions' => url('/api/v1/chat/completions'),
        'models' => url('/api/v1/models'),
        'hosting_mcp' => url('/api/mcp/hosting'),
        'hosting_mcp_info' => url('/api/mcp'),
        'auth' => 'Authorization: Bearer <api_key customer>',
    ]);
});

Route::get('v1/models', [ChatCompletionsController::class, 'models']);

Route::post('v1/chat/completions', [ChatCompletionsController::class, 'chat'])
    ->middleware('throttle:30,1');

// MCP hosting untuk agent AI pelanggan (auth: API key AI customer).
Route::get('mcp', [HostingMcpController::class, 'info']);
Route::match(['post', 'delete'], 'mcp/hosting', [HostingMcpController::class, 'handle'])
    ->middleware('throttle:60,1');
Route::get('mcp/hosting', [HostingMcpController::class, 'methodNotAllowed']);
Route::options('mcp/hosting', [HostingMcpController::class, 'preflight']);
