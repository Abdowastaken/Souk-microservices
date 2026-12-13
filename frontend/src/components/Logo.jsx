import { Tomate } from './illustrations/Produce';

export function Logo({ clair = false }: { clair?: boolean }) {
  return (
    <span className="inline-flex items-center gap-2">
      <Tomate className="h-8 w-8" />
      <span
        className={`font-display text-2xl font-extrabold tracking-tight ${clair ? 'text-white' : 'text-souk-800'}`}
      >
        Souk
      </span>
    </span>
  );
}
