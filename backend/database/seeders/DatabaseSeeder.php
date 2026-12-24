<?php

namespace Database\Seeders;

use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $supportAgents = collect([
            User::updateOrCreate(
                ['email' => 'support1@supportchat.local'],
                [
                    'name' => 'Support Agent 1',
                    'password' => 'Support123!',
                    'role' => User::ROLE_SUPPORT,
                ]
            ),
            User::updateOrCreate(
                ['email' => 'support2@supportchat.local'],
                [
                    'name' => 'Support Agent 2',
                    'password' => 'Support123!',
                    'role' => User::ROLE_SUPPORT,
                ]
            ),
        ]);

        $customerMessages = [
            'Здравствуйте! Помогите разобраться с проблемой.',
            'Я проверил, проблема всё ещё возникает.',
            'Спасибо, попробовал ваш вариант.',
            'Можете уточнить дополнительные детали?',
            'Отправляю дополнительную информацию.',
            'Проверил ещё раз, результат изменился.',
        ];

        $supportMessages = [
            'Здравствуйте! Готовы помочь. Опишите, пожалуйста, проблему подробнее.',
            'Спасибо за информацию. Проверяем ситуацию.',
            'Попробуйте выполнить предложенные действия.',
            'Уточнили причину проблемы. Сейчас объясним решение.',
            'Подскажите, пожалуйста, помогло ли это?',
            'Рады помочь! Если появятся вопросы, напишите нам.',
        ];

        for ($customerNumber = 1; $customerNumber <= 10; $customerNumber++) {
            $customer = User::updateOrCreate(
                ['email' => sprintf('customer%02d@supportchat.local', $customerNumber)],
                [
                    'name' => sprintf('Test Customer %02d', $customerNumber),
                    'password' => 'Customer123!',
                    'role' => User::ROLE_CUSTOMER,
                ]
            );

            for ($ticketNumber = 1; $ticketNumber <= 2; $ticketNumber++) {
                $subject = sprintf(
                    'Тестовое обращение %d клиента %02d',
                    $ticketNumber,
                    $customerNumber
                );

                $ticket = Ticket::updateOrCreate(
                    [
                        'user_id' => $customer->id,
                        'subject' => $subject,
                    ],
                    [
                        'status' => Ticket::STATUS_OPEN,
                        'closed_at' => null,
                        'archived_at' => null,
                        'archived_by' => null,
                    ]
                );

                $support = $supportAgents[
                    ($customerNumber + $ticketNumber - 2) % 2
                ];

                $supportReplies = $ticketNumber === 1
                    ? 1 + ($customerNumber % 3)
                    : 1 + (($customerNumber + 1) % 3);

                $sequence = 1;

                $this->createMessage(
                    $ticket,
                    $customer,
                    $customerMessages[($customerNumber - 1) % count($customerMessages)],
                    $sequence++
                );

                for ($reply = 1; $reply <= $supportReplies; $reply++) {
                    $this->createMessage(
                        $ticket,
                        $support,
                        $supportMessages[($customerNumber + $reply - 2) % count($supportMessages)],
                        $sequence++
                    );

                    if ($reply < $supportReplies) {
                        $this->createMessage(
                            $ticket,
                            $customer,
                            $customerMessages[($customerNumber + $reply - 1) % count($customerMessages)],
                            $sequence++
                        );
                    }
                }
            }
        }
    }

    private function createMessage(
        Ticket $ticket,
        User $author,
        string $body,
        int $sequence
    ): void {
        $hash = md5(sprintf(
            'supportchat-seed-ticket-%d-message-%d',
            $ticket->id,
            $sequence
        ));

        $uuid = sprintf(
            '%s-%s-%s-%s-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            substr($hash, 12, 4),
            substr($hash, 16, 4),
            substr($hash, 20, 12)
        );

        TicketMessage::updateOrCreate(
            [
                'ticket_id' => $ticket->id,
                'client_message_id' => $uuid,
            ],
            [
                'user_id' => $author->id,
                'body' => $body,
            ]
        );
    }
}
