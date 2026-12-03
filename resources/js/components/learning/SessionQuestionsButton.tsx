import { useState, type ReactNode } from 'react';
import { Dialog, DialogContent, DialogDescription, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { SessionQuestions } from './SessionQuestions';

export function SessionQuestionsButton({ url, title, className = 'btn btn-outline btn-sm', children }: {
    url: string;
    title: string;
    className?: string;
    children?: ReactNode;
}) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <button type="button" className={className}>{children ?? 'Questions'}</button>
            </DialogTrigger>
            <DialogContent className="learning-questions-dialog">
                <DialogTitle>Questions: {title}</DialogTitle>
                <DialogDescription>Ask questions and read staff replies for this session.</DialogDescription>
                {open && <SessionQuestions key={url} url={url} />}
            </DialogContent>
        </Dialog>
    );
}
