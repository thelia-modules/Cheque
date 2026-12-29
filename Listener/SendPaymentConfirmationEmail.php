<?php

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Cheque\Listener;

use Cheque\Cheque;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Thelia\Action\BaseAction;
use Thelia\Core\Event\Order\OrderEvent;
use Thelia\Core\Event\TheliaEvents;
use Thelia\Mailer\MailerFactory;
use Thelia\Model\OrderStatusQuery;

/**
 * Class SendEMail.
 *
 * @author Thelia <info@thelia.net>
 */
class SendPaymentConfirmationEmail extends BaseAction implements EventSubscriberInterface
{
    /**
     * @var MailerFactory
     */
    protected $mailer;

    public function __construct(MailerFactory $mailer)
    {
        $this->mailer = $mailer;
    }

    /**
     * @param orderEvent $event
     *
     * Check if we're the payment module, and send the payment confirmation email to the customer if it's the case
     */
    public function sendConfirmationEmail(OrderEvent $event): void
    {
        if ($event->getOrder()->getPaymentModuleId() === Cheque::getModuleId()) {
            if ($event->getOrder()->isPaid() && !$this->wasAlreadyPaid($event)) {
                $order = $event->getOrder();

                $this->mailer->sendEmailToCustomer(
                    'order_confirmation_cheque',
                    $order->getCustomer(),
                    [
                        'order_id' => $order->getId(),
                        'order_ref' => $order->getRef(),
                    ]
                );
            }
        }
    }

    /**
     * Whether the order was paid before this change: a parcel leaving or a preparation starting moves an
     * order between statuses that all stand for a paid one, and the payment was confirmed on the first.
     */
    private function wasAlreadyPaid(OrderEvent $event): bool
    {
        $previousStatusId = $event->getPreviousStatusId();

        return null !== $previousStatusId
            && true === OrderStatusQuery::create()->findPk($previousStatusId)?->isPaid(false);
    }

    /**
     * Runs below Thelia\Action\Order::updateStatus(), which is the listener that writes
     * the new status on the order: whether the order is paid for is read from the order
     * itself, so the answer is only the new one once that listener has been through.
     */
    public static function getSubscribedEvents(): array
    {
        return [
            TheliaEvents::ORDER_UPDATE_STATUS => ['sendConfirmationEmail', 100],
        ];
    }
}
