import { TRANSMISSION_COLUMN } from '~helpers/constants/columns';
import type { Torrent } from '~types/transmission';

export const getDownloadUrl = (
  torrent: Pick<Torrent, typeof TRANSMISSION_COLUMN.MAGNET_LINK>,
  suffix: '' | '/folder' = ''
): string | undefined => {
  const hash = /btih:([0-9a-f]{40})/i.exec(
    torrent[TRANSMISSION_COLUMN.MAGNET_LINK] ?? ''
  )?.[1];
  if (!hash) return undefined;
  return `http://${window.location.hostname}/pobierz/${hash.toLowerCase()}${suffix}`;
};
