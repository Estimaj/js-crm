/**
 * The "Cliente já existente" hint under Nome or Telefone. It is a hint, not a validation error, so it does not look like a failed save.
 */
export default function DuplicateClientWarning({ show }: { show: boolean }) {
    if (!show) {
        return null;
    }

    return (
        <p role="status" className="text-xs font-medium text-amber-700 dark:text-amber-400">
            Cliente já existente
        </p>
    );
}
