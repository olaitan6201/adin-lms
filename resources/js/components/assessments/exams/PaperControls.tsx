import { Icon } from '@/components/icons/Icon';
import { Card } from '@/components/ui/layout/Card';

type Props = {
    index: number;
    total: number;
    onStep: (delta: number) => void;
};

/**
 * The step buttons under the revealed question.
 *
 * The ends are disabled rather than wrapped, because the first and last question are real boundaries
 * and a button that pretends to move somewhere it cannot is worse than one that says it is done.
 */
export function PaperControls({ index, total, onStep }: Props) {
    return (
        <Card bodyClassName="p-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <button
                    type="button"
                    className="btn btn-outline"
                    disabled={index === 0}
                    onClick={() => onStep(-1)}
                >
                    <Icon
                        name="chevronLeft"
                        className="h-4 w-4"
                    />
                    <span>Previous</span>
                </button>
                <button
                    type="button"
                    className="btn btn-primary"
                    disabled={index >= total - 1}
                    onClick={() => onStep(1)}
                >
                    <span>Next question</span>
                    <Icon
                        name="chevronRight"
                        className="h-4 w-4"
                    />
                </button>
            </div>
        </Card>
    );
}
