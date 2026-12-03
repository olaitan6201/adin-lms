import { router } from '@inertiajs/react';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import type { LinkPicker } from '@/types/navigation/shell';

const titles: Record<LinkPicker['param'], string> = {
    offering: 'Choose a course offering',
    course: 'Choose a course',
    session: 'Choose a scheduled class',
};

/** The rail entry carries the lookup and the path template; one dialog serves desktop and mobile. */
export function TargetPicker({ picker, close }: { picker: LinkPicker | null; close: () => void }) {
    if (picker === null) {
        return null;
    }

    return <TargetPickerDialog picker={picker} close={close} />;
}

function TargetPickerDialog({ picker, close }: { picker: LinkPicker; close: () => void }) {
    const title = titles[picker.param];

    function open(option: ReferenceOption | null) {
        if (option === null) {
            return;
        }

        const record = encodeURIComponent(option.record ?? option.value);
        close();
        router.visit(picker.template.replace(`{${picker.param}}`, record));
    }

    return (
        <Dialog
            open
            onOpenChange={(next) => {
                if (!next) {
                    close();
                }
            }}
        >
            <DialogContent className="ws-confirm">
                <DialogTitle className="text-[15px]">{title}</DialogTitle>
                <DialogDescription className="mt-1.5 mb-4 text-[13px] leading-relaxed text-ink-500">
                    Type at least two characters, then choose the record to open.
                </DialogDescription>
                <SearchableSelect
                    href={picker.lookup}
                    name={picker.param}
                    label={title}
                    onSelect={open}
                />
            </DialogContent>
        </Dialog>
    );
}
