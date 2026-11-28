import { communication } from '@/data/community/communication';
import { Communication } from '@/components/community/Communication';

export default function DemoAdminCommunication() {
    return <Communication role="admin" data={communication} />;
}