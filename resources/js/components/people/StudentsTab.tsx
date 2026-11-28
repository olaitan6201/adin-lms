import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { RegistryPanel } from '@/components/academics/RegistryPanel';

export function StudentsTab({ studentsHref }: { studentsHref: string }) {
    return (
        <RegistryPanel title="Student directory">
            <p>Student records and registration status are maintained in the student directory.</p>
            <p>
                Search by name, matric number or student reference, and open a student&apos;s academic history.
            </p>
            <Button asChild className="justify-self-start">
                <Link href={studentsHref}>Open student directory</Link>
            </Button>
        </RegistryPanel>
    );
}