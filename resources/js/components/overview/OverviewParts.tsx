import { type ReactNode } from 'react';
export { Tiles } from './Tiles';

type ColumnsProps = {
    left: ReactNode;
    right: ReactNode;
    seven?: boolean;
};

export function Columns({ left, right, seven = false }: ColumnsProps) {
    return (
        <div className="grid grid-cols-1 gap-5 xl:grid-cols-12">
            <div className={seven ? 'min-w-0 xl:col-span-7' : 'min-w-0 xl:col-span-8'}>{left}</div>
            <div className={seven ? 'min-w-0 xl:col-span-5' : 'min-w-0 xl:col-span-4'}>{right}</div>
        </div>
    );
}
