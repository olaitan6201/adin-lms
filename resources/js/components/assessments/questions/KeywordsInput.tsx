import { ChipListInput } from './ChipListInput';

type Props = {
    values: string[];
    onChange: (values: string[]) => void;
    error?: string;
};

export const maximumKeywords = 20;

/**
 * The words and phrases a good answer is expected to contain.
 *
 * The marker searches an answer for these; they are not the answer itself, so a partly matching
 * keyword still earns credit while the marking guide carries the full expectation.
 */
export function KeywordsInput({ values, onChange, error }: Props) {
    return (
        <ChipListInput
            name="keywords"
            label="Key points (optional)"
            values={values}
            onChange={onChange}
            maximum={maximumKeywords}
            noun="key points"
            addLabel="Add a key point"
            placeholder="Type a phrase, then Add"
            emptyNote="No key points yet — optional."
            hint="Words and phrases a good answer should mention. They help the person marking find the right part of the answer — they do not mark it for them."
            error={error}
        />
    );
}
