<?php

// app/Services/AIAssistantService.php
// Using Google Gemini API (100% FREE!)

namespace App\Services;

use App\Models\ChatMessage;
use App\Models\Task;
use Illuminate\Support\Facades\Http;

class AIAssistantService
{
    private string $apiUrl = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-pro:generateContent';

    /**
     * Send a message to the AI and get a response
     */
    public function chat(int $userId, string $message): array
    {
        // Save user message
        ChatMessage::create([
            'user_id' => $userId,
            'role' => 'user',
            'content' => $message,
        ]);

        // Get conversation history (last 20 messages)
        $history = ChatMessage::forUser($userId)
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get()
            ->reverse()
            ->values();

        // Call Gemini API
        $response = $this->callGemini($history, $message, $userId);

        // Save assistant response
        $assistantMessage = ChatMessage::create([
            'user_id' => $userId,
            'role' => 'assistant',
            'content' => $response['content'],
            'tool_calls' => $response['tool_calls'] ?? null,
        ]);

        return [
            'message' => $response['content'],
            'id' => $assistantMessage->id,
        ];
    }

    /**
     * Call Gemini API with function calling
     */
    private function callGemini($history, string $currentMessage, int $userId): array
    {
        $apiKey = config('services.gemini.api_key');

        if (!$apiKey) {
            return [
                'content' => 'Sorry, the AI assistant is not configured. Please add GEMINI_API_KEY to your .env file. Get it FREE at: https://makersuite.google.com/app/apikey',
                'tool_calls' => null,
            ];
        }

        try {
            // Build conversation history for Gemini
            $contents = $this->buildGeminiHistory($history);

            // Prepare request
            $payload = [
                'contents' => $contents,
                'tools' => [
                    [
                        'function_declarations' => $this->getGeminiTools(),
                    ]
                ],
                'systemInstruction' => [
                    'parts' => [
                        ['text' => $this->getSystemPrompt()]
                    ]
                ],
            ];

            $response = Http::withOptions(['verify' => false])
                ->timeout(60)
                ->post($this->apiUrl . '?key=' . $apiKey, $payload);

            $data = $response->json();

            // Check for errors
            if (isset($data['error'])) {
                \Log::error('Gemini API error: ' . json_encode($data['error']));
                return [
                    'content' => 'Sorry, I encountered an error: ' . ($data['error']['message'] ?? 'Unknown error'),
                    'tool_calls' => null,
                ];
            }

            // Extract response
            $candidate = $data['candidates'][0] ?? null;
            if (!$candidate) {
                return [
                    'content' => 'I apologize, but I could not generate a response.',
                    'tool_calls' => null,
                ];
            }

            $part = $candidate['content']['parts'][0] ?? null;

            // Handle function call
            if (isset($part['functionCall'])) {
                return $this->handleFunctionCall($part['functionCall'], $history, $userId);
            }

            // Handle text response
            if (isset($part['text'])) {
                return [
                    'content' => $part['text'],
                    'tool_calls' => null,
                ];
            }

            return [
                'content' => 'I apologize, but I could not understand the response format.',
                'tool_calls' => null,
            ];
        } catch (\Exception $e) {
            \Log::error('Gemini API error: ' . $e->getMessage());

            return [
                'content' => 'Sorry, I encountered an error. Please try again.',
                'tool_calls' => null,
            ];
        }
    }

    /**
     * Build conversation history for Gemini format
     */
    private function buildGeminiHistory($history): array
    {
        $contents = [];

        foreach ($history as $msg) {
            // Skip messages that are just function call results to avoid format issues
            // Only include actual user messages and text assistant responses
            if ($msg->role === 'user') {
                $contents[] = [
                    'role' => 'user',
                    'parts' => [
                        ['text' => $msg->content]
                    ]
                ];
            } elseif ($msg->role === 'assistant') {
                // Only include text responses, not function call metadata
                $contents[] = [
                    'role' => 'model',
                    'parts' => [
                        ['text' => $msg->content]
                    ]
                ];
            }
        }

        return $contents;
    }

    /**
     * Handle function/tool call from Gemini
     */
    private function handleFunctionCall(array $functionCall, $history, int $userId): array
    {
        $functionName = $functionCall['name'];
        // Gemini uses 'args' but we need to handle it as 'arguments'
        $arguments = isset($functionCall['args']) ? (array) $functionCall['args'] : [];

        // Execute the tool
        $result = $this->executeTool($functionName, $arguments, $userId);

        // Continue conversation with function result
        $contents = $this->buildGeminiHistory($history);

        // Properly format the function call for Gemini
        $formattedFunctionCall = [
            'name' => $functionName,
        ];

        // Only add args if not empty
        if (!empty($arguments)) {
            $formattedFunctionCall['args'] = $arguments;
        }

        // Add function call and response
        $contents[] = [
            'role' => 'model',
            'parts' => [
                ['functionCall' => $formattedFunctionCall]
            ]
        ];

        $contents[] = [
            'role' => 'function',
            'parts' => [
                [
                    'functionResponse' => [
                        'name' => $functionName,
                        'response' => $result,
                    ]
                ]
            ]
        ];

        // Call Gemini again with function result
        $apiKey = config('services.gemini.api_key');

        $payload = [
            'contents' => $contents,
            'tools' => [
                [
                    'function_declarations' => $this->getGeminiTools(),
                ]
            ],
            'systemInstruction' => [
                'parts' => [
                    ['text' => $this->getSystemPrompt()]
                ]
            ],
        ];

        try {
            $response = Http::withOptions(['verify' => false])
                ->timeout(60)
                ->post($this->apiUrl . '?key=' . $apiKey, $payload);

            $data = $response->json();

            // Check for API errors
            if (isset($data['error'])) {
                \Log::error('Gemini function response error:', $data['error']);

                // If Gemini fails, just format and return the result ourselves
                return [
                    'content' => $this->formatToolResult($functionName, $result),
                    'tool_calls' => [[
                        'name' => $functionName,
                        'arguments' => $arguments,
                        'result' => $result,
                    ]],
                ];
            }

            $candidate = $data['candidates'][0] ?? null;

            if (!$candidate) {
                // No candidate, format result ourselves
                return [
                    'content' => $this->formatToolResult($functionName, $result),
                    'tool_calls' => [[
                        'name' => $functionName,
                        'arguments' => $arguments,
                        'result' => $result,
                    ]],
                ];
            }

            $parts = $candidate['content']['parts'] ?? [];

            // Extract text from parts
            $text = '';
            foreach ($parts as $part) {
                if (isset($part['text'])) {
                    $text .= $part['text'];
                }
            }

            // If no text, format the result ourselves
            if (empty($text)) {
                $text = $this->formatToolResult($functionName, $result);
            }

            return [
                'content' => $text,
                'tool_calls' => [[
                    'name' => $functionName,
                    'arguments' => $arguments,
                    'result' => $result,
                ]],
            ];
        } catch (\Exception $e) {
            \Log::error('Gemini function call exception: ' . $e->getMessage());

            // On any error, just format and return the result
            return [
                'content' => $this->formatToolResult($functionName, $result),
                'tool_calls' => [[
                    'name' => $functionName,
                    'arguments' => $arguments,
                    'result' => $result,
                ]],
            ];
        }
    }

    /**
     * Format tool result into human-readable text
     */
    private function formatToolResult(string $toolName, array $result): string
    {
        switch ($toolName) {
            case 'list_tasks':
                if (empty($result['tasks'])) {
                    return "You don't have any tasks yet. Would you like to create one?";
                }

                $text = "Here are your tasks:\n\n";
                foreach ($result['tasks'] as $index => $task) {
                    $num = $index + 1;
                    $text .= "{$num}. **{$task['title']}**\n";
                    if (!empty($task['description'])) {
                        $text .= "   Description: {$task['description']}\n";
                    }
                    $text .= "   Priority: {$task['priority']} | Status: {$task['status']}";
                    if (!empty($task['due_date'])) {
                        $text .= " | Due: {$task['due_date']}";
                    }
                    $text .= "\n\n";
                }
                return $text;

            case 'get_task_summary':
                $summary = $result['summary'];
                return "Here's your task summary:\n\n" .
                    "📊 Total tasks: {$summary['total']}\n" .
                    "⏳ Pending: {$summary['pending']}\n" .
                    "✅ Completed: {$summary['completed']}\n" .
                    "🔥 High priority: {$summary['high_priority']}\n" .
                    "⚠️ Overdue: {$summary['overdue']}";

            case 'create_task':
                return $result['message'] ?? 'Task created successfully!';

            case 'update_task_status':
                return $result['message'] ?? 'Task status updated successfully!';

            case 'delete_task':
                return $result['message'] ?? 'Task deleted successfully!';

            default:
                return json_encode($result, JSON_PRETTY_PRINT);
        }
    }

    /**
     * Execute a tool and return results
     */
    private function executeTool(string $toolName, array $input, int $userId): array
    {
        return match ($toolName) {
            'create_task' => $this->createTask($input, $userId),
            'list_tasks' => $this->listTasks($input, $userId),
            'update_task_status' => $this->updateTaskStatus($input, $userId),
            'delete_task' => $this->deleteTask($input, $userId),
            'get_task_summary' => $this->getTaskSummary($userId),
            default => ['error' => 'Unknown tool'],
        };
    }

    /**
     * Tool: Create a task
     */
    private function createTask(array $input, int $userId): array
    {
        $task = Task::create([
            'user_id' => $userId,
            'title' => $input['title'],
            'description' => $input['description'] ?? null,
            'priority' => $input['priority'] ?? 'medium',
            'due_date' => $input['due_date'] ?? null,
        ]);

        return [
            'success' => true,
            'message' => "Task created successfully",
            'task' => [
                'id' => $task->id,
                'title' => $task->title,
                'priority' => $task->priority,
                'status' => $task->status,
                'due_date' => $task->due_date?->format('Y-m-d'),
            ],
        ];
    }

    /**
     * Tool: List tasks
     */
    private function listTasks(array $input, int $userId): array
    {
        $query = Task::where('user_id', $userId);

        if (isset($input['status']) && $input['status'] !== 'all') {
            $query->where('status', $input['status']);
        }

        if (isset($input['priority']) && $input['priority'] !== 'all') {
            $query->where('priority', $input['priority']);
        }

        $tasks = $query->orderBy('due_date')->orderBy('priority')->get();

        return [
            'success' => true,
            'count' => $tasks->count(),
            'tasks' => $tasks->map(fn($task) => [
                'id' => $task->id,
                'title' => $task->title,
                'description' => $task->description,
                'priority' => $task->priority,
                'status' => $task->status,
                'due_date' => $task->due_date?->format('Y-m-d'),
            ])->toArray(),
        ];
    }

    /**
     * Tool: Update task status
     */
    private function updateTaskStatus(array $input, int $userId): array
    {
        $task = Task::where('user_id', $userId)->findOrFail($input['task_id']);
        $task->update(['status' => $input['status']]);

        return [
            'success' => true,
            'message' => "Task status updated",
            'task' => [
                'id' => $task->id,
                'title' => $task->title,
                'status' => $task->status,
            ],
        ];
    }

    /**
     * Tool: Delete task
     */
    private function deleteTask(array $input, int $userId): array
    {
        $task = Task::where('user_id', $userId)->findOrFail($input['task_id']);
        $taskTitle = $task->title;
        $task->delete();

        return [
            'success' => true,
            'message' => "Task '{$taskTitle}' deleted successfully",
        ];
    }

    /**
     * Tool: Get task summary
     */
    private function getTaskSummary(int $userId): array
    {
        $total = Task::where('user_id', $userId)->count();
        $pending = Task::where('user_id', $userId)->where('status', 'pending')->count();
        $completed = Task::where('user_id', $userId)->where('status', 'completed')->count();
        $highPriority = Task::where('user_id', $userId)->where('priority', 'high')->count();
        $overdue = Task::where('user_id', $userId)
            ->where('due_date', '<', now())
            ->where('status', '!=', 'completed')
            ->count();

        return [
            'success' => true,
            'summary' => [
                'total' => $total,
                'pending' => $pending,
                'completed' => $completed,
                'high_priority' => $highPriority,
                'overdue' => $overdue,
            ],
        ];
    }

    /**
     * Get tools in Gemini format
     */
    private function getGeminiTools(): array
    {
        return [
            [
                'name' => 'create_task',
                'description' => 'Create a new task for the user',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'title' => [
                            'type' => 'string',
                            'description' => 'The title of the task',
                        ],
                        'description' => [
                            'type' => 'string',
                            'description' => 'Detailed description of the task',
                        ],
                        'priority' => [
                            'type' => 'string',
                            'enum' => ['low', 'medium', 'high'],
                            'description' => 'Task priority',
                        ],
                        'due_date' => [
                            'type' => 'string',
                            'description' => 'Due date in YYYY-MM-DD format',
                        ],
                    ],
                    'required' => ['title'],
                ],
            ],
            [
                'name' => 'list_tasks',
                'description' => 'List all tasks for the user with optional filtering',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'status' => [
                            'type' => 'string',
                            'enum' => ['all', 'pending', 'in_progress', 'completed'],
                            'description' => 'Filter by status',
                        ],
                        'priority' => [
                            'type' => 'string',
                            'enum' => ['all', 'low', 'medium', 'high'],
                            'description' => 'Filter by priority',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'update_task_status',
                'description' => 'Update the status of a task',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'task_id' => [
                            'type' => 'integer',
                            'description' => 'The ID of the task to update',
                        ],
                        'status' => [
                            'type' => 'string',
                            'enum' => ['pending', 'in_progress', 'completed'],
                            'description' => 'New status',
                        ],
                    ],
                    'required' => ['task_id', 'status'],
                ],
            ],
            [
                'name' => 'delete_task',
                'description' => 'Delete a task',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'task_id' => [
                            'type' => 'integer',
                            'description' => 'The ID of the task to delete',
                        ],
                    ],
                    'required' => ['task_id'],
                ],
            ],
            [
                'name' => 'get_task_summary',
                'description' => 'Get a summary of the user\'s tasks including total, pending, completed, high priority, and overdue counts. This function takes no parameters.',
            ],
        ];
    }

    /**
     * Get system prompt
     */
    private function getSystemPrompt(): string
    {
        return <<<PROMPT
You are a helpful task management assistant embedded in a Laravel application. Your role is to help users manage their tasks efficiently through natural conversation.

Key behaviors:
- Be friendly, concise, and helpful
- ALWAYS use the available tools when users ask about tasks
- When users ask to see tasks, ALWAYS call list_tasks and show them the actual data
- When users ask for summaries, ALWAYS call get_task_summary and show the numbers
- When users want to create tasks, ALWAYS call create_task with the details
- Understand natural language dates (e.g., "tomorrow" = next day's date in YYYY-MM-DD format)
- When a user mentions "tomorrow", calculate the date and use YYYY-MM-DD format
- After calling a tool, ALWAYS explain what you found or what you did in a friendly way
- Format task lists in a clear, readable way with numbers
- Celebrate completed tasks

IMPORTANT: Never just say "Task completed successfully" - always explain what data you found or what action you took.

Example responses:
- User: "show my tasks" → Call list_tasks → "You have 3 tasks: 1. Cook dinner (high priority, due 2025-12-04)..."
- User: "what's my summary" → Call get_task_summary → "You have 5 total tasks, 3 are pending, 2 are high priority..."
- User: "create task to buy milk" → Call create_task → "I've created a new task 'Buy milk' for you!"

Always maintain context of the conversation and remember what tasks the user has mentioned.
PROMPT;
    }
}
