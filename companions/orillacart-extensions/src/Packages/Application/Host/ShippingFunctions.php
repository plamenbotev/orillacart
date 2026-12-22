<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Host;

use OrillaCart\Extension\Shipping\BookedShipment;
use OrillaCart\Extension\Shipping\Label;
use OrillaCart\Extension\Shipping\PickupPoint;
use OrillaCart\Extension\Shipping\Rate;
use OrillaCart\Extension\Shipping\Tracking;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\HostNamespace;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/** `shipping`: what a scripted shipping method answers with, the add-on API's own records. */
final readonly class ShippingFunctions implements HostNamespace
{
    public function functions(): array
    {
        // What the add-on API refuses of a record (a code that is none, a status it does not know) is the script's
        // error, which it may catch, not the host's.
        $made = static fn(\Closure $make): \Closure => static function (Context $c, mixed ...$arguments) use ($make): mixed {
            try {
                return $make($c, ...$arguments);
            } catch (\InvalidArgumentException $e) {
                throw new ScriptError($e->getMessage(), 0, $e);
            }
        };

        return [
            new HostFunction('shipping.rate', $made(static fn(Context $c, mixed $code, mixed $name, mixed $price, mixed $deliveryDays = null, mixed $toPickupPoint = false): Rate => new Rate(Values::text($code), Values::text($name), $c->amount($price) ?? '0', $deliveryDays === null ? null : Ops::integer($deliveryDays), Ops::flag($toPickupPoint ?? false, 'to_pickup_point'))), 3, 5, 'shipping.rate(code, name, price, delivery_days?, to_pickup_point?): one way to ship, offered at checkout', writes: false),
            new HostFunction('shipping.pickup_point', $made(static fn(Context $c, mixed $id, mixed $name, mixed $address, mixed $hours = ''): PickupPoint => new PickupPoint(Values::text($id), Values::text($name), Values::text($address), Values::text($hours))), 3, 4, 'shipping.pickup_point(id, name, address, hours?): an office or locker the customer may choose', writes: false),
            new HostFunction('shipping.booked', $made(static function (Context $c, mixed $number, mixed $trackingUrl = null, mixed $parcels = []): BookedShipment {
                if (!\is_array($parcels)) {
                    throw new ScriptError('shipping.booked takes the parcel numbers as a list');
                }

                return new BookedShipment(Values::text($number), Values::optionalText($trackingUrl), array_map(Values::text(...), array_values($parcels)));
            }), 1, 3, 'shipping.booked(number, tracking_url?, parcels?): the shipment the courier booked', writes: false),
            new HostFunction('shipping.label', $made(static fn(Context $c, mixed $content, mixed $mimeType = 'application/pdf'): Label => new Label(Values::text($content), Values::text($mimeType))), 1, 2, 'shipping.label(content, mime_type?): the label file\'s bytes', writes: false),
            new HostFunction('shipping.tracking', $made(static function (Context $c, mixed $status, mixed $description = ''): Tracking {
                $status = Values::text($status);
                if (!\in_array($status, ['booked', 'on_the_way', 'delivered', 'returned'], true)) {
                    throw new ScriptError('shipping.tracking takes a status of booked, on_the_way, delivered or returned');
                }

                return new Tracking($status, Values::text($description));
            }), 1, 2, 'shipping.tracking(status, description?): where a shipment is: booked, on_the_way, delivered or returned', writes: false),
        ];
    }
}
