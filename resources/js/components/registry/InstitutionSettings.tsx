import { type ChangeEvent, useRef, useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
import { Field } from './Desk';
import { PlatformFeatures } from './PlatformFeatures';
import { Switches, type SwitchList } from './RegistrySwitches';

export function InstitutionSettings({
    policy,
    identity,
    features,
}: {
    policy: SwitchList;
    identity: {
        name: string;
        system: string;
        email: string;
        logo: string;
    };
    features: string[][];
}) {
    const picker = useRef<HTMLInputElement>(null);
    const [logo, setLogo] = useState(identity.logo);

    function replaceLogo(event: ChangeEvent<HTMLInputElement>) {
        const file = event.target.files?.[0];
        if (!file || !['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) {
            return;
        }

        const reader = new FileReader();
        reader.onload = () => setLogo(String(reader.result));
        reader.readAsDataURL(file);
    }

    return (
        <>
            <div className="grid gap-5 xl:grid-cols-2">
                <Card title="Institution identity" subtitle="Branding, name and the links shown across the interface">
                    <div className="space-y-3">
                        <Field label="Institution name" value={identity.name} />
                        <Field label="System name" value={identity.system} />
                        <Field label="Support email" type="email" value={identity.email} />
                        <div>
                            <p className="label">Logo</p>
                            <div className="flex items-center gap-3 [&_.btn-sm]:leading-5">
                                <span className="grid size-11 place-items-center rounded-xl border border-ink-100 bg-white">
                                    <img className="h-9 w-auto" src={logo} alt="Institution crest" />
                                </span>
                                <Action size="sm" onClick={() => picker.current?.click()}>
                                    Replace logo
                                </Action>
                                <input
                                    hidden
                                    ref={picker}
                                    type="file"
                                    aria-label="Institution logo"
                                    accept="image/png,image/jpeg,image/webp"
                                    onChange={replaceLogo}
                                />
                            </div>
                        </div>
                    </div>
                </Card>
                <Card title="Platform policy" subtitle="Defaults that apply to every user and course">
                    <Switches items={policy} />
                    <div className="mt-4 grid grid-cols-2 gap-3">
                        <Field label="Idle timeout" options={['30 minutes', '15 minutes', '60 minutes']} />
                        <Field label="Upload limit" options={['200 MB', '100 MB', '500 MB']} />
                    </div>
                </Card>
            </div>
            <PlatformFeatures features={features} />
        </>
    );
}