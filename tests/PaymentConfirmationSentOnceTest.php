<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Cheque\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Cheque\Listener\SendPaymentConfirmationEmail;
use Thelia\Action\Order as OrderAction;
use Thelia\Core\Event\Order\OrderEvent;
use Thelia\Core\Event\TheliaEvents;
use Thelia\Mailer\MailerFactory;
use Thelia\Model\Order;
use Thelia\Model\OrderQuery;
use Thelia\Model\OrderStatus;
use Thelia\Model\OrderStatusQuery;
use Thelia\Test\IntegrationTestCase;

/**
 * The confirmation of a payment goes out when the order becomes paid, and never again while it moves between the
 * statuses of a paid order: a first parcel leaving ("partially shipped") stands for "paid" too.
 */
final class PaymentConfirmationSentOnceTest extends IntegrationTestCase
{
    /** @var list<string> what the module sent or asked for, in order */
    private array $sent = [];

    /**
     * @param list<string> $moves
     */
    #[DataProvider('movesOfAPaidOrder')]
    public function testTheConfirmationIsNotSentAgainOnceTheOrderIsPaid(array $moves): void
    {
        $order = $this->createFixtureFactory()->order(null, ['postage' => 100, 'paymentModuleCode' => 'Cheque']);

        $this->move($order, OrderStatus::CODE_PAID);
        self::assertSame(['order_confirmation_cheque'], $this->sent);

        foreach ($moves as $statusCode) {
            $this->move($order, $statusCode);
        }

        self::assertSame(['order_confirmation_cheque'], $this->sent);
    }

    /**
     * The listener reads the status the core wrote, and the one the order had before: both are known only after it.
     */
    public function testTheListenerRunsAfterTheCoreHasWrittenTheNewStatus(): void
    {
        self::assertLessThan(
            OrderAction::getSubscribedEvents()[TheliaEvents::ORDER_UPDATE_STATUS][1],
            SendPaymentConfirmationEmail::getSubscribedEvents()[TheliaEvents::ORDER_UPDATE_STATUS][1],
        );
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function movesOfAPaidOrder(): iterable
    {
        yield 'first parcel' => [['partially_shipped']];
        yield 'preparation, then first parcel' => [[OrderStatus::CODE_PROCESSING, 'partially_shipped']];
    }

    /**
     * The core changes the status, then the listener under test reads the event the core filled in.
     */
    private function move(Order $order, string $statusCode): void
    {
        $status = OrderStatusQuery::create()->findOneByCode($statusCode) ?? self::fail("No $statusCode status.");
        $current = OrderQuery::create()->findPk($order->getId()) ?? self::fail('The order is gone.');
        $event = (new OrderEvent($current))->setStatus($status->getId());

        static::getContainer()->get('event_dispatcher')->dispatch($event, TheliaEvents::ORDER_UPDATE_STATUS);
        (new SendPaymentConfirmationEmail($this->recordingMailer()))->sendConfirmationEmail($event);
    }

    private function recordingMailer(): MailerFactory
    {
        $mailer = $this->createStub(MailerFactory::class);
        $mailer->method('sendEmailToCustomer')->willReturnCallback(function (string $message): void {
            $this->sent[] = $message;
        });

        return $mailer;
    }
}
