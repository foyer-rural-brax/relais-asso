/** Habillage commun des cartes d'activité : liseré plein pour les miennes, pointillés pour les suivies. */
export const cardClass = (followed: boolean, own: boolean) =>
  followed ? 'border-dashed border-accented' : own ? 'border-default border-l-4 border-l-primary' : 'border-default'
