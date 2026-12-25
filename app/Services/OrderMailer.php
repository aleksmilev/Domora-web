<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Mailer;
use App\Core\View;

final class OrderMailer implements OrderNotifier
{
    public function __construct(
        private Mailer $mailer,
        private View $view,
        private Content $content,
    ) {
    }

    public function sendCustomer(array $order, array $items): bool
    {
        // Editable text may contain line breaks; they are not allowed in a mail subject.
        $brand = trim((string) preg_replace('/\s+/u', ' ', $this->content->get('shared.brandName')));
        $ref = (string) ($order['reference'] ?? '');
        $subject = 'Поръчка #' . $ref . ' – ' . $brand;
        $body = $this->view->render('emails/order-customer.txt', [
            'order' => $order,
            'items' => $items,
            'brand' => $brand,
            'shop' => $this->content->get('shared.shop'),
            'phone' => $this->content->get('shared.phone'),
            'email' => $this->content->get('shared.email'),
        ]);
        $replyTo = $this->content->get('shared.email');
        return $this->mailer->send(
            (string) ($order['email'] ?? ''),
            $subject,
            $body,
            $replyTo !== '' ? $replyTo : null
        );
    }

    public function sendShop(array $order, array $items): bool
    {
        $ref = (string) ($order['reference'] ?? '');
        $subject = 'Нова поръчка #' . $ref;
        $body = $this->view->render('emails/order-shop.txt', [
            'order' => $order,
            'items' => $items,
            'adminUrl' => rtrim((string) config('app_url'), '/') . '/admin/manage?tab=orders',
        ]);
        $to = (string) config('mail.orders_to');
        $replyTo = (string) ($order['email'] ?? '');
        return $this->mailer->send(
            $to,
            $subject,
            $body,
            $replyTo !== '' ? $replyTo : null
        );
    }
}
