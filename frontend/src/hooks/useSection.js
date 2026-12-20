import { useParams } from 'react-router-dom';
import { sectionActive } from '../config/navigation';

/** Section courante d'un espace, lue dans l'URL (/admin/marches → « marches »). */
export function useSection(role) {
  const { section } = useParams();

  return sectionActive(role, section)?.cle;
}
