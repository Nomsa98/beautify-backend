<?php

namespace App\Http\Middleware;

use App\Service\AuditTrailService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

class AuditTrailMiddleware
{
    /**
     * Handle an incoming request and log audit trail.
     */
    public function handle(Request $request, Closure $next): BaseResponse
    {
        $startTime = microtime(true);
        $requestId = Str::uuid()->toString();
        
        // Store request ID for correlation
        $request->attributes->set('audit_request_id', $requestId);
        
        // Skip if audit logging is disabled or route is excluded
        if (!$this->shouldLogRequest($request)) {
            return $next($request);
        }
        
        // Log incoming request
        $this->logRequest($request, $requestId);
        
        // Process the request
        $response = $next($request);
        
        // Log response
        $this->logResponse($request, $response, $requestId, $startTime);
        
        return $response;
    }
    
    /**
     * Determine if the request should be logged
     */
    private function shouldLogRequest(Request $request): bool
    {
        // Check if HTTP logging is enabled
        if (!config('audit.http_logging.enabled', false)) {
            return false;
        }
        
        // Check excluded routes
        $excludedRoutes = config('audit.http_logging.excluded_routes', []);
        foreach ($excludedRoutes as $pattern) {
            if (Str::is($pattern, $request->path())) {
                return false;
            }
        }
        
        // Check excluded methods
        $excludedMethods = config('audit.http_logging.excluded_methods', []);
        if (in_array($request->method(), $excludedMethods)) {
            return false;
        }
        
        return true;
    }
    
    /**
     * Log incoming request
     */
    private function logRequest(Request $request, string $requestId): void
    {
        $context = [
            'request_id' => $requestId,
            'method' => $request->method(),
            'url' => $request->fullUrl(),
            'path' => $request->path(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'headers' => $this->sanitizeHeaders($request->headers->all()),
            'query_parameters' => $request->query(),
        ];
        
        // Log request body if enabled and within size limits
        if (config('audit.http_logging.log_request_body', false)) {
            $body = $request->getContent();
            $maxSize = config('audit.http_logging.max_body_size', 10240);
            
            if (strlen($body) <= $maxSize) {
                $context['request_body'] = $this->sanitizeRequestBody($body, $request);
            } else {
                $context['request_body'] = '[BODY TOO LARGE - ' . strlen($body) . ' bytes]';
            }
        }
        
        // Add user context if authenticated
        if (Auth::check()) {
            $context['user_id'] = Auth::id();
            $context['user_email'] = Auth::user()->email ?? null;
        }
        
        AuditTrailService::log(
            actionType: 'HTTP Request',
            changes: $context,
            description: "{$request->method()} {$request->path()}",
            object: 'HTTP',
            metadata: ['type' => 'request']
        );
    }
    
    /**
     * Log response
     */
    private function logResponse(Request $request, BaseResponse $response, string $requestId, float $startTime): void
    {
        $duration = round((microtime(true) - $startTime) * 1000, 2); // milliseconds
        
        $context = [
            'request_id' => $requestId,
            'status_code' => $response->getStatusCode(),
            'status_text' => Response::$statusTexts[$response->getStatusCode()] ?? 'Unknown',
            'duration_ms' => $duration,
            'memory_usage' => memory_get_peak_usage(true),
            'response_headers' => $this->sanitizeHeaders($response->headers->all()),
        ];
        
        // Log response body if enabled and within size limits
        if (config('audit.http_logging.log_response_body', false)) {
            $body = $response->getContent();
            $maxSize = config('audit.http_logging.max_body_size', 10240);
            
            if (strlen($body) <= $maxSize) {
                $context['response_body'] = $this->sanitizeResponseBody($body);
            } else {
                $context['response_body'] = '[BODY TOO LARGE - ' . strlen($body) . ' bytes]';
            }
        }
        
        // Determine outcome based on status code
        $outcome = $response->getStatusCode() < 400 ? 'success' : 'failed';
        
        AuditTrailService::log(
            actionType: 'HTTP Response',
            actionOutcome: $outcome,
            changes: $context,
            description: "{$request->method()} {$request->path()} - {$response->getStatusCode()} ({$duration}ms)",
            object: 'HTTP',
            metadata: ['type' => 'response']
        );
        
        // Log slow requests
        if ($duration > 5000) { // 5 seconds
            AuditTrailService::system(
                'Slow Request Detected',
                [
                    'request_id' => $requestId,
                    'duration_ms' => $duration,
                    'method' => $request->method(),
                    'path' => $request->path(),
                    'memory_usage' => $context['memory_usage'],
                ]
            );
        }
        
        // Log failed requests with additional context
        if ($response->getStatusCode() >= 500) {
            AuditTrailService::failed(
                'HTTP Server Error',
                "Server error {$response->getStatusCode()} for {$request->method()} {$request->path()}",
                [
                    'request_id' => $requestId,
                    'status_code' => $response->getStatusCode(),
                    'duration_ms' => $duration,
                    'memory_usage' => $context['memory_usage'],
                ]
            );
        }
    }
    
    /**
     * Sanitize headers to remove sensitive information
     */
    private function sanitizeHeaders(array $headers): array
    {
        $sensitiveHeaders = [
            'authorization',
            'cookie',
            'x-api-key',
            'x-auth-token',
            'x-csrf-token',
            'x-xsrf-token',
        ];
        
        foreach ($sensitiveHeaders as $header) {
            $headerKey = strtolower($header);
            foreach ($headers as $key => $value) {
                if (strtolower($key) === $headerKey) {
                    $headers[$key] = ['***REDACTED***'];
                }
            }
        }
        
        return $headers;
    }
    
    /**
     * Sanitize request body
     */
    private function sanitizeRequestBody(string $body, Request $request): mixed
    {
        // Try to decode JSON
        $decoded = json_decode($body, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $this->sanitizeArray($decoded);
        }
        
        // Handle form data
        if ($request->isMethod('POST') && $request->header('Content-Type') === 'application/x-www-form-urlencoded') {
            parse_str($body, $formData);
            return $this->sanitizeArray($formData);
        }
        
        // Return raw body if it's not too sensitive
        if ($this->containsSensitiveData($body)) {
            return '[SENSITIVE DATA REDACTED]';
        }
        
        return $body;
    }
    
    /**
     * Sanitize response body
     */
    private function sanitizeResponseBody(string $body): mixed
    {
        // Try to decode JSON
        $decoded = json_decode($body, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $this->sanitizeArray($decoded);
        }
        
        return $body;
    }
    
    /**
     * Sanitize array data recursively
     */
    private function sanitizeArray(array $data): array
    {
        $sensitiveKeys = [
            'password',
            'password_confirmation',
            'token',
            'secret',
            'key',
            'api_key',
            'credit_card',
            'ssn',
            'social_security_number',
        ];
        
        foreach ($data as $key => $value) {
            if (in_array(strtolower($key), $sensitiveKeys)) {
                $data[$key] = '***REDACTED***';
            } elseif (is_array($value)) {
                $data[$key] = $this->sanitizeArray($value);
            }
        }
        
        return $data;
    }
    
    /**
     * Check if body contains sensitive data patterns
     */
    private function containsSensitiveData(string $body): bool
    {
        $sensitivePatterns = [
            '/password/i',
            '/token/i',
            '/secret/i',
            '/key/i',
            '/credit.?card/i',
            '/ssn/i',
            '/social.?security/i',
        ];
        
        foreach ($sensitivePatterns as $pattern) {
            if (preg_match($pattern, $body)) {
                return true;
            }
        }
        
        return false;
    }
}
