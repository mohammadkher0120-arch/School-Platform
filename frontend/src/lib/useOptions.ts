import { useResource } from './useKeyset';

/**
 * Loads the options of a form select (courses, teachers, groups) only while the form is open, and reloads when it
 * opens again so a record added meanwhile appears.
 */
export function useOptionList<T>(load: (signal: AbortSignal) => Promise<T[]>, enabled: boolean, key: string) {
  return useResource<T[]>((signal) => (enabled ? load(signal) : Promise.resolve([])), `${key}:${enabled ? 'open' : 'closed'}`);
}
