<?php

namespace App\Ai\Tools\Concerns;

use App\Models\AgentExecution;
use App\Models\AgentToolCall;
use App\Models\Company;
use Throwable;

trait LogsToolCalls
{
    /**
     * Execute a tool callback while recording status, input/result summary, and duration.
     *
     * @param  array<string, mixed>  $inputSummary
     * @param  callable(): array<string, mixed>  $callback
     */
    protected function recordToolCall(
        Company $company,
        AgentExecution $execution,
        string $toolName,
        array $inputSummary,
        callable $callback,
    ): string {
        $start = hrtime(true);

        try {
            $result = $callback();
            $durationMs = (int) round((hrtime(true) - $start) / 1_000_000);

            AgentToolCall::create([
                'company_id' => $company->id,
                'execution_id' => $execution->id,
                'tool_name' => $toolName,
                'status' => 'success',
                'input_summary' => $inputSummary,
                'result_summary' => $result,
                'duration_ms' => $durationMs,
                'created_at' => now(),
            ]);

            return (string) json_encode($result);
        } catch (Throwable $e) {
            $durationMs = (int) round((hrtime(true) - $start) / 1_000_000);

            AgentToolCall::create([
                'company_id' => $company->id,
                'execution_id' => $execution->id,
                'tool_name' => $toolName,
                'status' => 'error',
                'input_summary' => $inputSummary,
                'result_summary' => ['error' => mb_substr($e->getMessage(), 0, 500)],
                'duration_ms' => $durationMs,
                'created_at' => now(),
            ]);

            return (string) json_encode(['error' => 'Unable to complete tool lookup.']);
        }
    }
}
