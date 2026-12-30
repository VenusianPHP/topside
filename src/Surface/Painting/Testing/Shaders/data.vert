#version 450

/* One rectangle, or one for each of four elements of a table this stage reads, a pixel wide each. */

layout(std140, set = 0, binding = 0) uniform Values {
    vec4 area;      /* left, right, bottom and top, in clip space */
    ivec4 reads;    /* what the fragment stage reads; 1 when places are read here; the picture's width */
} values;

layout(set = 0, binding = 1) uniform usampler2D bytes_read;

void main() {
    vec2 corner = vec2(float(gl_VertexIndex & 1), float(gl_VertexIndex >> 1));
    vec2 at = vec2(mix(values.area.x, values.area.y, corner.x), mix(values.area.z, values.area.w, corner.y));

    if (values.reads.y == 1) {
        float place = float(texelFetch(bytes_read, ivec2(gl_InstanceIndex, 0), 0).r);

        at.x = (place + corner.x) / float(values.reads.z) * 2.0 - 1.0;
    }

    gl_Position = vec4(at, 0.0, 1.0);
}
