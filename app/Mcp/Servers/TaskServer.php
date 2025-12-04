<?php

namespace App\Mcp\Servers;

use App\Models\Task;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Resource;

class TaskServer extends Server
{
    /**
     * The MCP server's name.
     */
    protected string $name = 'Task Server';

    /**
     * The MCP server's version.
     */
    protected string $version = '0.0.1';

    /**
     * The MCP server's instructions for the LLM.
     */
    protected string $instructions = <<<'MARKDOWN'
        Instructions describing how to use the server and its features.
    MARKDOWN;

    /**
     * The tools registered with this MCP server.
     *
     * @var array<int, class-string<\Laravel\Mcp\Server\Tool>>
     */
    /**
     * Define the tools available to the AI assistant.
     */
    public function tools(): array
    {
        return [
            Tool::make('create_task')
                ->description('Create a new task for the user')
                ->string('title', 'The title of the task', required: true)
                ->string('description', 'Detailed description of the task')
                ->enum('priority', ['low', 'medium', 'high'], 'Task priority', default: 'medium')
                ->string('due_date', 'Due date in YYYY-MM-DD format')
                ->handle(function ($arguments) {
                    $user = auth()->user();

                    $task = Task::create([
                        'user_id' => $user->id,
                        'title' => $arguments['title'],
                        'description' => $arguments['description'] ?? null,
                        'priority' => $arguments['priority'] ?? 'medium',
                        'due_date' => $arguments['due_date'] ?? null,
                    ]);

                    return [
                        'success' => true,
                        'message' => "Task '{$task->title}' created successfully!",
                        'task' => [
                            'id' => $task->id,
                            'title' => $task->title,
                            'priority' => $task->priority,
                            'status' => $task->status,
                            'due_date' => $task->due_date?->format('Y-m-d'),
                        ],
                    ];
                }),

            Tool::make('list_tasks')
                ->description('List all tasks for the user with optional filtering')
                ->enum('status', ['all', 'pending', 'in_progress', 'completed'], 'Filter by status', default: 'all')
                ->enum('priority', ['all', 'low', 'medium', 'high'], 'Filter by priority', default: 'all')
                ->handle(function ($arguments) {
                    $user = auth()->user();
                    $query = Task::forUser($user->id);

                    if ($arguments['status'] !== 'all') {
                        $query->where('status', $arguments['status']);
                    }

                    if ($arguments['priority'] !== 'all') {
                        $query->where('priority', $arguments['priority']);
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
                            'created_at' => $task->created_at->format('Y-m-d H:i'),
                        ])->toArray(),
                    ];
                }),

            Tool::make('update_task_status')
                ->description('Update the status of a task')
                ->integer('task_id', 'The ID of the task to update', required: true)
                ->enum('status', ['pending', 'in_progress', 'completed'], 'New status', required: true)
                ->handle(function ($arguments) {
                    $user = auth()->user();
                    $task = Task::forUser($user->id)->findOrFail($arguments['task_id']);

                    $task->update(['status' => $arguments['status']]);

                    return [
                        'success' => true,
                        'message' => "Task '{$task->title}' status updated to '{$task->status}'",
                        'task' => [
                            'id' => $task->id,
                            'title' => $task->title,
                            'status' => $task->status,
                        ],
                    ];
                }),

            Tool::make('delete_task')
                ->description('Delete a task')
                ->integer('task_id', 'The ID of the task to delete', required: true)
                ->handle(function ($arguments) {
                    $user = auth()->user();
                    $task = Task::forUser($user->id)->findOrFail($arguments['task_id']);

                    $taskTitle = $task->title;
                    $task->delete();

                    return [
                        'success' => true,
                        'message' => "Task '{$taskTitle}' has been deleted",
                    ];
                }),

            Tool::make('get_task_summary')
                ->description('Get a summary of the user\'s tasks')
                ->handle(function ($arguments) {
                    $user = auth()->user();

                    $summary = [
                        'total' => Task::forUser($user->id)->count(),
                        'pending' => Task::forUser($user->id)->pending()->count(),
                        'completed' => Task::forUser($user->id)->completed()->count(),
                        'high_priority' => Task::forUser($user->id)->highPriority()->count(),
                        'overdue' => Task::forUser($user->id)
                            ->where('due_date', '<', now())
                            ->where('status', '!=', 'completed')
                            ->count(),
                    ];

                    return [
                        'success' => true,
                        'summary' => $summary,
                        'message' => "You have {$summary['total']} total tasks, {$summary['pending']} pending, and {$summary['overdue']} overdue",
                    ];
                }),
        ];
    }

    /**
     * Define prompts that guide AI interactions.
     */
    public function prompts(): array
    {
        return [
            Prompt::make('daily_overview')
                ->description('Get a daily overview and suggestions')
                ->argument('focus', 'What to focus on today')
                ->template(function ($arguments) {
                    $focus = $arguments['focus'] ?? 'all tasks';

                    return <<<PROMPT
                    You are a helpful task management assistant. Please:

                    1. Get the task summary using get_task_summary
                    2. List all pending tasks using list_tasks
                    3. Focus on: {$focus}
                    4. Provide a friendly overview of what the user should focus on today
                    5. Highlight any overdue or high-priority tasks
                    6. Offer to help with any specific tasks

                    Be conversational and supportive!
                    PROMPT;
                }),

            Prompt::make('cleanup_completed')
                ->description('Help clean up completed tasks')
                ->template(function () {
                    return <<<PROMPT
                    You are a helpful task management assistant. Please:

                    1. List all completed tasks using list_tasks with status=completed
                    2. Ask the user if they want to delete any completed tasks
                    3. Offer to delete tasks that are older than a certain date
                    4. Be helpful and don't delete anything without confirmation
                    PROMPT;
                }),
        ];
    }

    /**
     * Define resources that the AI can read.
     */
    public function resources(): array
    {
        return [
            Resource::make('tasks://all')
                ->name('All Tasks')
                ->description('Complete list of all user tasks')
                ->mimeType('application/json')
                ->handle(function () {
                    $user = auth()->user();
                    $tasks = Task::forUser($user->id)->orderBy('due_date')->get();

                    return response()->json([
                        'tasks' => $tasks->map(fn($task) => [
                            'id' => $task->id,
                            'title' => $task->title,
                            'description' => $task->description,
                            'priority' => $task->priority,
                            'status' => $task->status,
                            'due_date' => $task->due_date?->format('Y-m-d'),
                        ]),
                    ]);
                }),
        ];
    }
}
