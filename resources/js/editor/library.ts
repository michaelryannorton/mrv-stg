import { createContext, useContext } from 'react';
import { type LibraryPicture } from './types';

/** The picture library, for the picture chooser, the text field and the preview. */
export const Library = createContext<{ pictures: LibraryPicture[]; refresh: () => void }>({ pictures: [], refresh: () => {} });

export const useLibrary = () => useContext(Library);
