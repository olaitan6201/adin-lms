import { Head } from '@inertiajs/react';
import { DeliveryRegister } from '@/components/registry/delivery/DeliveryRegister';
import type { DeliveryDeskData } from '@/types/registry/delivery';

export default function AdminDelivery(props: DeliveryDeskData) {
    return (
        <>
            <Head title="Course delivery" />
            <DeliveryRegister {...props} />
        </>
    );
}
