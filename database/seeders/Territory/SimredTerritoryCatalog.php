<?php

namespace Database\Seeders\Territory;

/**
 * Catálogo oficial «mun_reg.xlsx»: provincia, municipio y región de los 87 municipios.
 * Dos nombres se completan porque el archivo los trae recortados o sin tilde:
 * GENERAL JOSÉ MANUEL PANDO («General Jose Manuel») y Waldo Ballivián («Waldo Ballivian»).
 */
final class SimredTerritoryCatalog
{
    /**
     * Nombres anteriores al catálogo oficial. Permiten renombrar la fila existente en lugar de duplicarla.
     *
     * @var array<string, string>
     */
    private const PREVIOUS_NAMES = [
        'SUR YUNGAS' => 'SUD YUNGAS',
        'GENERAL JOSÉ MANUEL PANDO' => 'JOSÉ MANUEL PANDO',
        'Villa Ancoraimes' => 'Ancoraimes',
        'Puerto Mayor de Carabuco' => 'Puerto Carabuco',
        'Sicasica' => 'Sica Sica',
        'Puerto Mayor de Guaqui' => 'Puerto Guaqui',
        'La (Marka) San Andrés de Machaca' => 'San Andrés de Machaca',
        'Jesús de Machaka' => 'Jesús de Machaca',
        'Puerto Pérez' => 'Puerto Peréz',
    ];

    /** @return array<string, array<string, list<string>>> */
    public static function regions(): array
    {
        return [
            'REGIÓN METROPOLITANA' => [
                'MURILLO' => [
                    'Nuestra Señora de La Paz',
                    'El Alto',
                    'Achocalla',
                    'Mecapaca',
                    'Palca',
                ],
                'LOS ANDES' => [
                    'Laja',
                    'Pucarani',
                ],
                'INGAVI' => [
                    'Viacha',
                ],
            ],
            'REGIÓN VALLES INTERANDINOS SUR' => [
                'LOAYZA' => [
                    'Malla',
                    'Sapahaqui',
                    'Cairoma',
                    'Yaco',
                    'Luribay',
                ],
                'INQUISIVI' => [
                    'Ichoca',
                    'Quime',
                    'Colquiri',
                    'Inquisivi',
                    'Villa Libertad Licoma',
                ],
            ],
            'REGIÓN VALLES INTERANDINOS NORTE' => [
                'BAUTISTA SAAVEDRA' => [
                    'Charazani',
                    'Curva',
                ],
                'MUÑECAS' => [
                    'Aucapata',
                    'Ayata',
                    'Chuma',
                ],
                'LARECAJA' => [
                    'Combaya',
                    'Quiabaya',
                    'Sorata',
                    'Tacacoma',
                ],
                'CAMACHO' => [
                    'Mocomoco',
                ],
                'FRANZ TAMAYO' => [
                    'Pelechuco',
                ],
            ],
            'REGIÓN YUNGAS' => [
                'INQUISIVI' => [
                    'Cajuata',
                ],
                'SUR YUNGAS' => [
                    'Chulumani',
                    'Irupana',
                    'Yanacachi',
                    'Palos Blancos',
                    'La Asunta',
                ],
                'NOR YUNGAS' => [
                    'Coroico',
                    'Coripata',
                ],
            ],
            'REGIÓN ALTIPLANO SUR' => [
                'INGAVI' => [
                    'La (Marka) San Andrés de Machaca',
                    'Jesús de Machaka',
                ],
                'GUALBERTO VILLARROEL' => [
                    'San Pedro de Curahuara',
                    'Chacarilla',
                    'Papel Pampa',
                ],
                'PACAJES' => [
                    'Corocoro',
                    'Caquiaviri',
                    'Calacoto',
                    'Comanche',
                    'Charaña',
                    'Waldo Ballivián',
                    'Nazacara de Pacajes',
                    'Santiago de Callapa',
                ],
                'GENERAL JOSÉ MANUEL PANDO' => [
                    'Santiago de Machaca',
                    'Catacora',
                ],
                'AROMA' => [
                    'Sicasica',
                    'Umala',
                    'Ayo Ayo',
                    'Calamarca',
                    'Patacamaya',
                    'Colquencha',
                    'Collana',
                ],
            ],
            'REGIÓN ALTIPLANO NORTE' => [
                'OMASUYOS' => [
                    'Achacachi',
                    'Villa Ancoraimes',
                    'Chua Cocani',
                    'Huarina',
                    'Huatajata',
                    'Santiago de Huata',
                ],
                'CAMACHO' => [
                    'Escoma',
                    'Humanata',
                    'Puerto Acosta',
                    'Puerto Mayor de Carabuco',
                ],
                'INGAVI' => [
                    'Desaguadero',
                    'Puerto Mayor de Guaqui',
                    'Taraco',
                    'Tiahuanacu',
                ],
                'LOS ANDES' => [
                    'Batallas',
                    'Puerto Pérez',
                ],
                'MANCO KAPAC' => [
                    'Copacabana',
                    'San Pedro de Tiquina',
                    'Tito Yupanqui',
                ],
            ],
            'REGIÓN AMAZÓNICA' => [
                'ABEL ITURRALDE' => [
                    'Ixiamas',
                    'San Buenaventura',
                ],
                'CARANAVI' => [
                    'Alto Beni',
                    'Caranavi',
                ],
                'FRANZ TAMAYO' => [
                    'Apolo',
                ],
                'LARECAJA' => [
                    'Guanay',
                    'Mapiri',
                    'Teoponte',
                    'Tipuani',
                ],
            ],
        ];
    }

    /** @return list<string> */
    public static function namesFor(string $name): array
    {
        return array_values(array_filter([$name, self::PREVIOUS_NAMES[$name] ?? null]));
    }

    /** @return list<string> */
    public static function provinces(): array
    {
        $names = [];

        foreach (self::regions() as $provinces) {
            foreach (array_keys($provinces) as $province) {
                $names[$province] = true;
            }
        }

        return array_keys($names);
    }
}
