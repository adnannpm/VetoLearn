<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class RecordStudentApiMetrics
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $name = $request->route()?->getName();
        if ($name === null || ! str_starts_with($name, 'api.v1.')) {
            return;
        }
        $status = $response->getStatusCode();
        $key = ['day' => today()->toDateString(), 'route' => $name, 'status' => $status];
        $bucket = DB::table('student_api_metrics')->where($key);

        try {
            if ((clone $bucket)->increment('requests') === 0
                && DB::table('student_api_metrics')->insertOrIgnore([...$key, 'requests' => 1]) === 0) {
                $bucket->increment('requests');
            }
        } catch (QueryException $error) {
            report($error);
        }
    }
}
