import { Head } from '@inertiajs/react';
import { DeliveryRegister } from '@/components/registry/delivery/DeliveryRegister';
import type { DeliveryIntakeData } from '@/components/registry/delivery/intakeTypes';

export default function AdminDelivery(props: DeliveryIntakeData) {
    return (
        <>
            <Head title="Course delivery" />
            <DeliveryRegister {...props} />
        </>
    );
}
