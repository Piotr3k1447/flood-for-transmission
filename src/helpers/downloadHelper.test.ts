import { expect, it } from 'vitest';
import { TRANSMISSION_COLUMN } from '~helpers/constants/columns';
import { getDownloadUrl } from './downloadHelper';

const HASH = 'ABCDEF0123456789abcdef0123456789ABCDEF01';
const torrent = (link: string) => ({ [TRANSMISSION_COLUMN.MAGNET_LINK]: link });

it('uses the hash of the magnet link', () => {
  const url = getDownloadUrl(torrent(`magnet:?xt=urn:btih:${HASH}&dn=a`));
  expect(url).toBe(
    `http://${window.location.hostname}/pobierz/${HASH.toLowerCase()}`
  );
});

it('can take the whole folder', () => {
  const link = `magnet:?xt=urn:btih:${HASH}`;
  expect(getDownloadUrl(torrent(link), '/folder')).toMatch(/\/folder$/);
});

it('has no url without a hash', () => {
  expect(getDownloadUrl(torrent(''))).toBeUndefined();
});
