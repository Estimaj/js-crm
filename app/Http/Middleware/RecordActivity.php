<?php

namespace App\Http\Middleware;

use App\Services\Activity\ActivityEntryService;
use Closure;
use Illuminate\Contracts\Support\MessageBag;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as PageResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Sentry\SentrySdk;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records a Staff member's requests as Activity entries (ADR 0012). The request is read while it is handled, the
 * entry is built and written after the response is sent, and nothing here may change the response: a failure is only
 * reported.
 */
class RecordActivity
{
    private const SEEN = 'activity.seen';

    /** Shared with every page and never worth keeping. */
    private const SKIPPED_PROPS = ['name', 'quote'];

    public function __construct(private readonly ActivityEntryService $entries) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('activity.enabled')) {
            return $next($request);
        }

        // Read before the controller: signing out forgets the Staff member, and a form request can change the input.
        $before = rescue(fn () => ['user' => $request->user()?->getAuthIdentifier(), 'input' => $this->input($request)]);

        $response = $next($request);

        // Read now: the session is saved, and flashed messages age, before the response is sent.
        rescue(fn () => $request->attributes->set(self::SEEN, $this->seen($request, $response, $before)));

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        $seen = $request->attributes->get(self::SEEN);

        if ($seen === null) {
            return;
        }

        rescue(fn () => $this->entries->record(
            $seen['request'],
            $seen['input'],
            $this->output($response, $seen['flashed']),
        ));
    }

    /**
     * Null when this request is not recorded: no Staff member was signed in before or after it was handled.
     *
     * @param  array{user: mixed, input: array<array-key, mixed>|null}|null  $before
     * @return array<string, mixed>|null
     */
    private function seen(Request $request, Response $response, ?array $before): ?array
    {
        // The second read is for signing in, where the Staff member is known only afterwards.
        $user = $before['user'] ?? $request->user()?->getAuthIdentifier();

        if ($user === null) {
            return null;
        }

        $trace = SentrySdk::getCurrentHub()->getSpan()?->getTraceId();

        return [
            'request' => [
                'user_id' => $user,
                'method' => $request->method(),
                'route_name' => $request->route()?->getName(),
                'address' => $request->getRequestUri(),
                'status' => $response->getStatusCode(),
                'duration_ms' => max(0, (int) round((microtime(true) - (float) $request->server('REQUEST_TIME_FLOAT')) * 1000)),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'trace_id' => $trace === null ? null : (string) $trace,
            ],
            'input' => $before['input'] ?? null,
            'flashed' => $response->isRedirection() ? $this->flashed($request) : [],
        ];
    }

    /**
     * The query and body, with each upload as its name, type and size.
     *
     * @return array<array-key, mixed>|null
     */
    private function input(Request $request): ?array
    {
        $input = array_replace_recursive($request->input(), $this->uploads($request->allFiles()));

        return $input === [] ? null : $input;
    }

    /**
     * @param  array<array-key, mixed>  $files
     * @return array<array-key, mixed>
     */
    private function uploads(array $files): array
    {
        return array_map(fn (UploadedFile|array $file): array => is_array($file) ? $this->uploads($file) : [
            'name' => $file->getClientOriginalName(),
            'type' => $file->getClientMimeType(),
            'size' => $file->isValid() ? $file->getSize() : null,
        ], $files);
    }

    /**
     * The validation errors and flash messages this response left for the next page.
     *
     * @return array<string, mixed>
     */
    private function flashed(Request $request): array
    {
        if (! $request->hasSession()) {
            return [];
        }

        $flash = [];

        foreach ($request->session()->get('_flash.new', []) as $key) {
            $flash[$key] = $request->session()->get($key);
        }

        $errors = $flash['errors'] ?? null;
        // The old input repeats what was sent.
        unset($flash['errors'], $flash['_old_input']);

        return array_filter([
            'errors' => $errors instanceof ViewErrorBag
                ? array_merge(...array_values(array_map(fn (MessageBag $bag) => $bag->getMessages(), $errors->getBags())))
                : null,
            'flash' => $flash,
        ]);
    }

    /** @param  array<string, mixed>  $flashed */
    private function output(Response $response, array $flashed): mixed
    {
        // Inertia sends a full-page redirect as a 409 with this header.
        $target = $response->headers->get('X-Inertia-Location')
            ?? ($response->isRedirection() ? $response->headers->get('Location') : null);

        if ($target !== null) {
            return ['redirect' => $target, ...$flashed];
        }

        // The exception of a failed request is in Sentry.
        if ($response->getStatusCode() >= 400) {
            return null;
        }

        if ($response->headers->has('Content-Disposition')) {
            return ['file' => $this->download($response)];
        }

        if (($page = $this->page($response)) !== null) {
            return ['component' => $page['component'], 'props' => Arr::except($page['props'], self::SKIPPED_PROPS)];
        }

        return $response instanceof JsonResponse ? $response->getData(true) : null;
    }

    /**
     * The Inertia page as the browser gets it: the JSON body of an XHR visit, or the data of a full page load.
     *
     * @return array{component: string, props: array<string, mixed>}|null
     */
    private function page(Response $response): ?array
    {
        if ($response instanceof JsonResponse) {
            return $response->headers->has('X-Inertia') ? $response->getData(true) : null;
        }

        $view = $response instanceof PageResponse ? $response->original : null;

        if (! $view instanceof View || ! isset($view->getData()['page'])) {
            return null;
        }

        return json_decode(json_encode($view->getData()['page'], JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * A file's name, type and size, read from the headers and never from its content.
     *
     * @return array{name: string|null, type: string|null, size: int|null}
     */
    private function download(Response $response): array
    {
        $disposition = HeaderUtils::combine(HeaderUtils::split((string) $response->headers->get('Content-Disposition'), ';='));
        // `filename*` holds the real name when it has accents: utf-8''Jo%C3%A3o.pdf.
        $encoded = $disposition['filename*'] ?? null;
        $size = $response->headers->get('Content-Length')
            ?? ($response instanceof BinaryFileResponse ? $response->getFile()->getSize() : null);

        return [
            'name' => is_string($encoded) ? rawurldecode(Str::after($encoded, "''")) : ($disposition['filename'] ?? null),
            'type' => $response->headers->get('Content-Type'),
            'size' => $size === null ? null : (int) $size,
        ];
    }
}
